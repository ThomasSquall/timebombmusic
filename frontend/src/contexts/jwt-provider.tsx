import axios from "axios";
import { AUTH_UNAUTHORIZED_EVENT } from "services/external-api.service";
import React, {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  ReactNode,
} from "react";
import {
  getCurrentUser,
  impersonateUser,
  stopImpersonation,
} from "../services/user.service";
import { CurrentUser, ImpersonatorInfo } from "types/User";
import { normalizeCurrentUser } from "utils/normalize-current-user";

const API_URL = process.env.REACT_APP_API_SERVER_URL;
const TOKEN_KEY = "token";

/**
 * A token is considered expired this many seconds before its real `exp`, so a
 * request started right before expiry does not reach the server with a dead
 * token.
 */
const EXPIRY_SKEW_SECONDS = 60;

// ---------------------------------------------------------------------------
// Token helpers (no signature verification: the server is the authority, the
// client only reads `exp` to decide when to refresh).
// ---------------------------------------------------------------------------

const decodeJwtPayload = (token: string): Record<string, unknown> | null => {
  try {
    const part = token.split(".")[1];
    if (!part) {
      return null;
    }
    let base64 = part.replace(/-/g, "+").replace(/_/g, "/");
    while (base64.length % 4) {
      base64 += "=";
    }
    const json = decodeURIComponent(
      Array.from(atob(base64))
        .map((c) => "%" + c.charCodeAt(0).toString(16).padStart(2, "0"))
        .join(""),
    );
    const payload = JSON.parse(json);
    return payload && typeof payload === "object" ? payload : null;
  } catch {
    return null;
  }
};

/** Expiry of the token in ms since epoch, or null if it cannot be read. */
export const getTokenExpiry = (token: string): number | null => {
  const exp = decodeJwtPayload(token)?.exp;
  return typeof exp === "number" ? exp * 1000 : null;
};

/**
 * True when the token is expired (or about to be, within the skew). A token
 * whose `exp` cannot be read is treated as valid and left to the server.
 */
export const isTokenExpired = (
  token: string,
  skewSeconds: number = EXPIRY_SKEW_SECONDS,
  now: number = Date.now(),
): boolean => {
  const expiry = getTokenExpiry(token);
  if (expiry === null) {
    return false;
  }
  return expiry - skewSeconds * 1000 <= now;
};

const readStoredToken = (): string | null => {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
};

const writeStoredToken = (token: string | null) => {
  try {
    if (token) {
      localStorage.setItem(TOKEN_KEY, token);
    } else {
      localStorage.removeItem(TOKEN_KEY);
    }
  } catch {
    // storage unavailable (private mode): the session just won't persist
  }
};

const extractErrorMessage = (error: any, fallback: string): string => {
  const data = error?.response?.data;
  if (data && typeof data.message === "string" && data.message) {
    return data.message;
  }
  if (data && typeof data.error === "string" && data.error) {
    return data.error;
  }
  if (error?.response === undefined) {
    return "Impossibile contattare il server. Controlla la connessione.";
  }
  return fallback;
};

// ---------------------------------------------------------------------------
// API calls that don't go through user.service
// ---------------------------------------------------------------------------

const requestLogin = async (email: string, password: string) => {
  try {
    const response = await axios.post(API_URL + "/login", { email, password });
    const token: string | undefined = response.data?.token;
    if (!token) {
      return { token: null, error: "Token non ricevuto dal server." };
    }
    return { token, error: null };
  } catch (error: any) {
    const message = extractErrorMessage(error, "Credenziali non valide.");
    console.error("Login failed:", message);
    return { token: null, error: message };
  }
};

const requestLogout = async (token: string) => {
  try {
    await axios.post(API_URL + "/logout", null, {
      headers: { Authorization: `Bearer ${token}` },
    });
  } catch (error: any) {
    // The local session is already gone; a failed server call is not fatal.
    console.error("Logout failed:", extractErrorMessage(error, "logout error"));
  }
};

const requestRefresh = async (token: string): Promise<string> => {
  const response = await axios.get(API_URL + "/refresh-token", {
    headers: { Authorization: `Bearer ${token}` },
  });
  const refreshed: string | undefined = response.data?.token;
  if (!refreshed) {
    throw new Error("Token non ricevuto durante il refresh");
  }
  return refreshed;
};

// ---------------------------------------------------------------------------
// Context
// ---------------------------------------------------------------------------

export interface AuthUser extends CurrentUser {
  impersonator: ImpersonatorInfo | null;
  isImpersonating: boolean;
}

type ActionResult = { success: boolean; error: string | null };

export interface JWTContextType {
  user: AuthUser | null;
  isAuthenticated: boolean;
  /** True only while the session stored at app start is being restored. */
  loading: boolean;
  login: (email: string, password: string) => Promise<ActionResult>;
  logout: () => Promise<void>;
  /**
   * Returns a valid access token, refreshing it (once, shared by all callers)
   * when it is expired. Returns "" when there is no session or the refresh
   * failed (the session is then cleared). Referentially stable.
   */
  getAccessTokenSilently: () => Promise<string>;
  /**
   * Replaces the session token (e.g. the one returned by change-password),
   * persists it and reloads the current user. Resolves to true when the user
   * was loaded.
   */
  setSessionToken: (token: string) => Promise<boolean>;
  impersonate: (userId: number) => Promise<ActionResult>;
  stopImpersonation: () => Promise<ActionResult>;
}

const JWTContext = createContext<JWTContextType | undefined>(undefined);

export const useAuth = () => {
  const context = useContext(JWTContext);
  if (!context) {
    throw new Error("useAuth must be used within an AuthProvider");
  }
  return context;
};

interface JWTProviderProps {
  children: ReactNode;
}

const toAuthUser = (data: CurrentUser): AuthUser => {
  const normalized = normalizeCurrentUser(data);
  return {
    ...normalized,
    impersonator: normalized.impersonator ?? null,
    isImpersonating: normalized.isImpersonating ?? false,
  };
};

export const JWTProvider: React.FC<JWTProviderProps> = ({ children }) => {
  const [user, setUser] = useState<AuthUser | null>(null);
  const [loading, setLoading] = useState(true);

  /** Single in-flight refresh shared by every caller. */
  const refreshPromiseRef = useRef<Promise<string> | null>(null);
  /**
   * Bumped whenever the session is replaced or cleared, so async work started
   * for an older session (a slow user fetch, a refresh) can't overwrite it.
   */
  const sessionGenerationRef = useRef(0);

  const clearSession = useCallback(() => {
    sessionGenerationRef.current += 1;
    refreshPromiseRef.current = null;
    writeStoredToken(null);
    setUser(null);
  }, []);

  /**
   * Refreshes the stored token. Concurrent callers get the same promise: it is
   * created synchronously, before any await, so only one /refresh-token call
   * is ever made per expired token (the backend blacklists the old token on
   * the first refresh, with no grace period). Resolves to "" on failure, after
   * clearing the session.
   */
  const refreshAccessToken = useCallback((): Promise<string> => {
    if (refreshPromiseRef.current) {
      return refreshPromiseRef.current;
    }

    const oldToken = readStoredToken();
    if (!oldToken) {
      return Promise.resolve("");
    }

    const generation = sessionGenerationRef.current;

    const promise = requestRefresh(oldToken)
      .then((newToken) => {
        if (generation !== sessionGenerationRef.current) {
          // Session was replaced/cleared meanwhile: don't resurrect it.
          return readStoredToken() ?? "";
        }
        writeStoredToken(newToken);
        return newToken;
      })
      .catch((error: any) => {
        // Another tab may have refreshed the same token first.
        const current = readStoredToken();
        if (current && current !== oldToken && !isTokenExpired(current)) {
          return current;
        }
        if (generation === sessionGenerationRef.current) {
          console.error(
            "Token refresh failed:",
            extractErrorMessage(error, error?.message ?? "refresh error"),
          );
          clearSession();
        }
        return "";
      })
      .finally(() => {
        if (refreshPromiseRef.current === promise) {
          refreshPromiseRef.current = null;
        }
      });

    refreshPromiseRef.current = promise;
    return promise;
  }, [clearSession]);

  const getAccessTokenSilently = useCallback(async (): Promise<string> => {
    // Everything up to the refresh call is synchronous, so parallel callers
    // all see the same in-flight promise.
    if (refreshPromiseRef.current) {
      return refreshPromiseRef.current;
    }
    const token = readStoredToken();
    if (!token) {
      return "";
    }
    if (!isTokenExpired(token)) {
      return token;
    }
    return refreshAccessToken();
  }, [refreshAccessToken]);

  /**
   * Loads the current user for `token` (which must already be stored).
   * On 401 it refreshes once and retries; if the session is not recoverable
   * (refresh failed, 401/403/404) it is cleared. A network/server error keeps
   * the stored token but leaves the user unset.
   */
  const loadUser = useCallback(
    async (token: string): Promise<boolean> => {
      const generation = sessionGenerationRef.current;

      let accessToken = token;
      if (isTokenExpired(accessToken)) {
        accessToken = await refreshAccessToken();
        if (!accessToken) {
          return false;
        }
      }

      let response = await getCurrentUser({ accessToken });

      if (response.status === 401) {
        if (generation !== sessionGenerationRef.current) {
          return false;
        }
        const refreshed = await refreshAccessToken();
        if (!refreshed) {
          return false;
        }
        accessToken = refreshed;
        response = await getCurrentUser({ accessToken });
      }

      if (generation !== sessionGenerationRef.current) {
        return false;
      }

      if (response.error || !response.data) {
        const status = response.status;
        if (status === 401 || status === 403 || status === 404) {
          clearSession();
        } else {
          console.error(
            "Unable to load the current user:",
            response.error?.message,
          );
          setUser(null);
        }
        return false;
      }

      setUser(toAuthUser(response.data as CurrentUser));
      return true;
    },
    [clearSession, refreshAccessToken],
  );

  const setSessionToken = useCallback(
    async (token: string): Promise<boolean> => {
      sessionGenerationRef.current += 1;
      refreshPromiseRef.current = null;
      writeStoredToken(token);
      return loadUser(token);
    },
    [loadUser],
  );

  // A revoked token (401 on an authenticated API call) ends the session,
  // unless the failing request used an older token that was since replaced.
  useEffect(() => {
    const onUnauthorized = (event: Event) => {
      const failedToken = (event as CustomEvent<{ token?: string }>).detail?.token;

      if (failedToken && failedToken === readStoredToken()) {
        clearSession();
      }
    };

    window.addEventListener(AUTH_UNAUTHORIZED_EVENT, onUnauthorized);

    return () => window.removeEventListener(AUTH_UNAUTHORIZED_EVENT, onUnauthorized);
  }, [clearSession]);

  // Restore the stored session on app start; stay in `loading` until done.
  useEffect(() => {
    let cancelled = false;
    const token = readStoredToken();

    if (!token) {
      setLoading(false);
      return;
    }

    loadUser(token)
      .catch((error) => {
        console.error("Session restore failed:", error);
      })
      .finally(() => {
        if (!cancelled) {
          setLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [loadUser]);

  const login = useCallback(
    async (email: string, password: string): Promise<ActionResult> => {
      const { token, error } = await requestLogin(email, password);
      if (!token) {
        return { success: false, error };
      }
      const loaded = await setSessionToken(token);
      if (!loaded) {
        return {
          success: false,
          error: "Accesso effettuato ma impossibile caricare il profilo. Riprova.",
        };
      }
      return { success: true, error: null };
    },
    [setSessionToken],
  );

  const logout = useCallback(async () => {
    const token = readStoredToken();
    clearSession();
    if (token) {
      await requestLogout(token);
    }
  }, [clearSession]);

  const swapToken = useCallback(
    async (
      request: (accessToken: string) => ReturnType<typeof stopImpersonation>,
      fallbackError: string,
    ): Promise<ActionResult> => {
      try {
        const accessToken = await getAccessTokenSilently();
        if (!accessToken) {
          return { success: false, error: "Token non disponibile" };
        }

        const response = await request(accessToken);
        if (response.error) {
          return { success: false, error: response.error.message };
        }

        const token = (response.data as { token?: string } | null)?.token;
        if (!token) {
          return { success: false, error: "Token non ricevuto" };
        }

        const loaded = await setSessionToken(token);
        if (!loaded) {
          return { success: false, error: fallbackError };
        }
        return { success: true, error: null };
      } catch (error: any) {
        return { success: false, error: error?.message ?? fallbackError };
      }
    },
    [getAccessTokenSilently, setSessionToken],
  );

  const impersonate = useCallback(
    (userId: number) =>
      swapToken(
        (accessToken) => impersonateUser({ accessToken, userId }),
        "Impossibile impersonare l'utente",
      ),
    [swapToken],
  );

  const handleStopImpersonation = useCallback(
    () =>
      swapToken(
        (accessToken) => stopImpersonation({ accessToken }),
        "Impossibile terminare l'impersonificazione",
      ),
    [swapToken],
  );

  const value = useMemo<JWTContextType>(
    () => ({
      user,
      isAuthenticated: !!user,
      loading,
      login,
      logout,
      getAccessTokenSilently,
      setSessionToken,
      impersonate,
      stopImpersonation: handleStopImpersonation,
    }),
    [
      user,
      loading,
      login,
      logout,
      getAccessTokenSilently,
      setSessionToken,
      impersonate,
      handleStopImpersonation,
    ],
  );

  return <JWTContext.Provider value={value}>{children}</JWTContext.Provider>;
};
