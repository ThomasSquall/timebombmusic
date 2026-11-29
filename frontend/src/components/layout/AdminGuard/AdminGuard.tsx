import React from "react";
import { Navigate } from "react-router-dom";
import { useAuth } from "contexts/jwt-provider";

type AdminGuardProps = {
  children: React.ReactNode;
};

/**
 * Renders children only for admins. Meant to sit inside a LoginGuard (which
 * handles the unauthenticated case); a logged-in non-admin goes to "/".
 * Note: while impersonating, `is_admin` is false (see normalizeCurrentUser).
 */
export const AdminGuard = ({ children }: AdminGuardProps): React.ReactElement => {
  const { user, loading } = useAuth();

  if (loading) {
    return <></>;
  }

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  if (!user.is_admin) {
    return <Navigate to="/" replace />;
  }

  return <>{children}</>;
};

export default AdminGuard;
