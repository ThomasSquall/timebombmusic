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
  const { isAuthenticated, loading } = useAuth();

  if (loading) {
    return <></>;
  }

  if (!isAuthenticated) {
    return <Navigate to="/login" replace state={{ from: location }} />;
  }

  return <><Freshchat isAuthenticated={isAuthenticated} />{children}</>;
};
export default LoginGuard;
