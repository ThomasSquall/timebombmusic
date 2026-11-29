import { CurrentUser } from "types/User";
import { useAuth } from "contexts/jwt-provider";

type UseUserReturnType = CurrentUser | undefined;

/**
 * The current (normalized) user, straight from the auth context: no extra
 * request, and it follows login/logout/impersonation automatically.
 * `undefined` while there is no authenticated user.
 */
export const useUser = (): UseUserReturnType => {
  const { user } = useAuth();
  return user ?? undefined;
};
