import { AxiosRequestConfig } from "axios";
import { ApiResponse } from "models/api-response";
import { callExternalApi } from "./external-api.service";

const apiServerUrl = process.env.REACT_APP_API_SERVER_URL;

type ResetPasswordParams = {
  token: string;
  email: string;
  password: string;
  passwordConfirmation: string;
};

export const requestPasswordReset = async (
  email: string
): Promise<ApiResponse> => {
  const config: AxiosRequestConfig = {
    url: `${apiServerUrl}/password/forgot`,
    method: "POST",
    headers: { "content-type": "application/json" },
    data: { email },
  };

  return callExternalApi({ config });
};

export const resetPassword = async ({
  token,
  email,
  password,
  passwordConfirmation,
}: ResetPasswordParams): Promise<ApiResponse> => {
  const config: AxiosRequestConfig = {
    url: `${apiServerUrl}/password/reset`,
    method: "POST",
    headers: { "content-type": "application/json" },
    data: {
      token,
      email,
      password,
      password_confirmation: passwordConfirmation,
    },
  };

  return callExternalApi({ config });
};
