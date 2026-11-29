import React from "react";
import Freshchat from "components/core/Freshchat";
import { useAuth } from "contexts/jwt-provider";
import { Navigate, useLocation } from "react-router-dom";

type LoginGuardProps = {
  children: React.ReactNode;
};

export const LoginGuard = ({
  children,
}: LoginGuardProps): React.ReactElement => {
  const location = useLocation();
  const { isAuthenticated, loading, user } = useAuth();

  if (loading) {
    return <></>;
  }

  if (!isAuthenticated) {
    return <Navigate to="/login" replace state={{ from: location }} />;
  }

  // Keyed by user id: when the session identity changes (start/stop
  // impersonation) every protected page remounts, so user-scoped state
  // (todos, analytics, chat threads and subscriptions) is reloaded instead of
  // showing the previous user's data.
  return (
    <React.Fragment key={user?.id ?? "anonymous"}>
      <Freshchat isAuthenticated={isAuthenticated} />
      {children}
    </React.Fragment>
  );
};
export default LoginGuard;
