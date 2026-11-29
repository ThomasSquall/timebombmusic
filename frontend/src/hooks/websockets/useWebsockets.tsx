import Pusher from "pusher-js";
import Echo from "laravel-echo";
import axios from "axios";
import { useEffect, useRef, useState } from "react";
import { useAuth } from "contexts/jwt-provider";

if (process.env.NODE_ENV === "development") {
  Pusher.logToConsole = true;
}

(window as any).Pusher = Pusher;

const apiServerUrl = process.env.REACT_APP_WEBSOCKET_SERVER_URL;

const DEFAULT_APP_KEY = "7f438hb78f334890rt8h34";
const DEFAULT_WS_PORT = 6001;

const resolveTls = (): boolean => {
  const value = process.env.REACT_APP_WS_TLS;
  if (value === "true") return true;
  if (value === "false") return false;
  return window.location.protocol === "https:";
};

type TokenGetter = () => Promise<string>;

// Module-level singleton shared by every consumer of useWebsockets.
let echoInstance: Echo | undefined;
let consumers = 0;
let tokenGetter: TokenGetter | undefined;

const createEcho = (): Echo => {
  const forceTLS = resolveTls();
  const port = Number(process.env.REACT_APP_WS_PORT) || DEFAULT_WS_PORT;

  const options = {
    broadcaster: "pusher",
    key: process.env.REACT_APP_PUSHER_APP_KEY || DEFAULT_APP_KEY,
    cluster: "mt1",
    forceTLS,
    encrypted: forceTLS,
    wsHost: process.env.REACT_APP_WS_HOST || window.location.hostname,
    wsPort: port,
    wssPort: port,
    enableStats: false,
    enabledTransports: ["ws", "wss"],
    // The token is fetched when a channel is authorized, so refreshed
    // tokens are always used.
    authorizer: (channel: { name: string }) => ({
      authorize: (
        socketId: string,
        callback: (error: Error | null, data?: any) => void
      ) => {
        (async () => {
          if (!tokenGetter) {
            throw new Error("No access token available");
          }
          const accessToken = await tokenGetter();
          const response = await axios.post(
            apiServerUrl + "/auth",
            { socket_id: socketId, channel_name: channel.name },
            {
              headers: {
                Authorization: "Bearer " + accessToken,
                Accept: "application/json",
              },
            }
          );
          callback(null, response.data);
        })().catch((error) => callback(error as Error));
      },
    }),
  };

  return new Echo(options as any);
};

type UseWebsocketsReturnType = {
  echo?: Echo;
};

export const useWebsockets = (): UseWebsocketsReturnType => {
  const [echo, setEcho] = useState<Echo>();
  const { getAccessTokenSilently } = useAuth();
  const getterRef = useRef<TokenGetter>(getAccessTokenSilently);
  getterRef.current = getAccessTokenSilently;

  useEffect(() => {
    tokenGetter = () => getterRef.current();
    consumers += 1;

    if (!echoInstance) {
      echoInstance = createEcho();
    }
    setEcho(echoInstance);

    return () => {
      consumers -= 1;
      if (consumers === 0) {
        echoInstance?.disconnect();
        echoInstance = undefined;
        tokenGetter = undefined;
      }
    };
  }, []);

  return {
    echo,
  };
};
