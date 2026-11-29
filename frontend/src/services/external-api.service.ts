import axios, { AxiosError, AxiosRequestConfig, AxiosResponse } from "axios";
import { ApiResponse } from "models/api-response";
import { AppError } from "models/app-error";

export const AUTH_UNAUTHORIZED_EVENT = "auth:unauthorized";

export const callExternalApi = async (options: {
  config: AxiosRequestConfig;
}): Promise<ApiResponse> => {
  try {
    const response: AxiosResponse = await axios(options.config);
    const { data } = response;

    return {
      data,
      error: null,
    };
  } catch (error) {
    if (axios.isAxiosError(error)) {
      const axiosError = error as AxiosError;

      const { response } = axiosError;

      // An authenticated call rejected with 401 means the token was revoked
      // server-side (e.g. password changed elsewhere): let the auth provider
      // end the session. The token is passed so a stale one is ignored.
      if (response?.status === 401) {
        const authHeader = String(
          (options.config.headers as Record<string, unknown> | undefined)
            ?.Authorization ?? ""
        );
        const token = authHeader.replace(/^Bearer\s+/i, "");

        if (token) {
          window.dispatchEvent(
            new CustomEvent(AUTH_UNAUTHORIZED_EVENT, { detail: { token } })
          );
        }
      }

      let message = "http request failed";

      if (response && response.statusText) {
        message = response.statusText;
      }

      if (axiosError.message) {
        message = axiosError.message;
      }

      if (response && response.data && (response.data as AppError).message) {
        message = (response.data as AppError).message;
      }

      return {
        data: null,
        error: {
          message,
        },
      };
    }

    return {
      data: null,
      error: {
        message: (error as Error).message,
      },
    };
  }
};
