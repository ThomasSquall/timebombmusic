import axios, { AxiosRequestConfig } from "axios";
import { ApiResponse } from "models/api-response";
import { callExternalApi } from "./external-api.service";

const apiServerUrl = process.env.REACT_APP_API_SERVER_URL;

/**
 * ApiResponse plus the HTTP status (null for network errors) and Laravel
 * validation errors (422 `errors` bag), for callers that must branch on them.
 */
export type ApiResponseWithStatus = ApiResponse & {
  status: number | null;
  validationErrors?: Record<string, string[]>;
};

const callApiWithStatus = async (
  config: AxiosRequestConfig,
): Promise<ApiResponseWithStatus> => {
  try {
    const response = await axios(config);
    return { data: response.data, error: null, status: response.status };
  } catch (error: any) {
    if (axios.isAxiosError(error)) {
      const response = error.response;
      const body = response?.data as
        | { message?: unknown; error?: unknown; errors?: unknown }
        | undefined;

      let message = error.message || "http request failed";
      if (body && typeof body.message === "string" && body.message) {
        message = body.message;
      } else if (body && typeof body.error === "string" && body.error) {
        message = body.error;
      } else if (!response) {
        message = "Impossibile contattare il server.";
      }

      const validationErrors =
        body && body.errors && typeof body.errors === "object"
          ? (body.errors as Record<string, string[]>)
          : undefined;

      return {
        data: null,
        error: { message },
        status: response?.status ?? null,
        validationErrors,
      };
    }

    return {
      data: null,
      error: { message: (error as Error)?.message ?? "request failed" },
      status: null,
    };
  }
};

type GetCurrentUserParams = {
  accessToken: string;
};

type GetUserParams = GetCurrentUserParams & { id: number };
type UpdateUserParams = GetUserParams & { name: string };

type GetAllUsersParams = GetCurrentUserParams;

type CreateUserParams = {
  accessToken: string;
  email: string;
  fullName: string;
  password: string;
};

type ChangePasswordParams = {
  accessToken: string;
  currentPassword: string;
  newPassword: string;
  confirmNewPassword: string;
};

type ImpersonateUserParams = {
  accessToken: string;
  userId: number;
};

type StopImpersonationParams = {
  accessToken: string;
};

export const getCurrentUser = async ({
  accessToken,
}: GetCurrentUserParams): Promise<ApiResponseWithStatus> => {
  const config: AxiosRequestConfig = {
    url: `${apiServerUrl}/user/current`,
    method: "GET",
    headers: {
      "content-type": "application/json",
      Authorization: `Bearer ${accessToken}`,
    },
  };

  return callApiWithStatus(config);
};

export const getUser = async ({
  accessToken,
  id,
}: GetUserParams): Promise<ApiResponse> => {
  const config: AxiosRequestConfig = {
    url: `${apiServerUrl}/user/${id}`,
    method: "GET",
    headers: {
      "content-type": "application/json",
      Authorization: `Bearer ${accessToken}`,
    },
  };

  const { data, error } = await callExternalApi({ config });

  return {
    data,
    error,
  };
};

export const getAllUsers = async ({
  accessToken,
}: GetAllUsersParams): Promise<ApiResponse> => {
  const config: AxiosRequestConfig = {
    url: `${apiServerUrl}/user/all`,
    method: "GET",
    headers: {
      "content-type": "application/json",
      Authorization: `Bearer ${accessToken}`,
    },
  };

  const { data, error } = await callExternalApi({ config });

  return {
    data,
    error,
  };
};

export const updateUser = async ({
  accessToken,
  id,
  name,
}: UpdateUserParams): Promise<ApiResponse> => {
  const config: AxiosRequestConfig = {
    url: `${apiServerUrl}/user/${id}`,
    method: "PUT",
    headers: {
      "content-type": "application/json",
      Authorization: `Bearer ${accessToken}`,
    },
    data: {
      user: {
        name,
      },
    },
  };

  const { data, error } = await callExternalApi({ config });

  return {
    data,
    error,
  };
};

export const createUser = async ({
  accessToken,
  email,
  fullName,
  password,
}: CreateUserParams): Promise<ApiResponse> => {
  const config: AxiosRequestConfig = {
    url: `${apiServerUrl}/user`,
    method: "POST",
    headers: {
      "content-type": "application/json",
      Authorization: `Bearer ${accessToken}`,
    },
    data: {
      email,
      name: fullName,
      password,
    },
  };

  const { data, error } = await callExternalApi({ config });

  return {
    data,
    error,
  };
};

/**
 * PUT /user/change-password. On success `data` is `{ message, token }`: the
 * backend invalidates every older token, so the caller must store `token`
 * (see `useAuth().setSessionToken`).
 */
export const changePassword = async ({
  accessToken,
  currentPassword,
  newPassword,
  confirmNewPassword,
}: ChangePasswordParams): Promise<ApiResponseWithStatus> => {
  const config: AxiosRequestConfig = {
    url: `${apiServerUrl}/user/change-password`,
    method: "PUT",
    headers: {
      "content-type": "application/json",
      Authorization: `Bearer ${accessToken}`,
    },
    data: {
      current_password: currentPassword,
      new_password: newPassword,
      new_password_confirmation: confirmNewPassword, // matches Laravel's 'confirmed' rule
    },
  };

  return callApiWithStatus(config);
};

export const impersonateUser = async ({
  accessToken,
  userId,
}: ImpersonateUserParams): Promise<ApiResponse> => {
  const config: AxiosRequestConfig = {
    url: `${apiServerUrl}/user/${userId}/impersonate`,
    method: "POST",
    headers: {
      "content-type": "application/json",
      Authorization: `Bearer ${accessToken}`,
    },
  };

  const { data, error } = await callExternalApi({ config });

  return {
    data,
    error,
  };
};

export const stopImpersonation = async ({
  accessToken,
}: StopImpersonationParams): Promise<ApiResponse> => {
  const config: AxiosRequestConfig = {
    url: `${apiServerUrl}/user/stop-impersonation`,
    method: "POST",
    headers: {
      "content-type": "application/json",
      Authorization: `Bearer ${accessToken}`,
    },
  };

  const { data, error } = await callExternalApi({ config });

  return {
    data,
    error,
  };
};
