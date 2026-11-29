import React from "react";
import { act, render, waitFor } from "@testing-library/react";
import axios from "axios";
import { getCurrentUser } from "../services/user.service";
import {
  isTokenExpired,
  JWTContextType,
  JWTProvider,
  useAuth,
} from "./jwt-provider";

jest.mock("axios", () => ({
  __esModule: true,
  default: { get: jest.fn(), post: jest.fn() },
}));

jest.mock("../services/user.service", () => ({
  getCurrentUser: jest.fn(),
  impersonateUser: jest.fn(),
  stopImpersonation: jest.fn(),
}));

const mockedGet = axios.get as jest.Mock;
const mockedGetCurrentUser = getCurrentUser as jest.Mock;

const b64url = (obj: object) =>
  btoa(JSON.stringify(obj)).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");

const makeToken = (expInSeconds: number, sub = "1") =>
  `${b64url({ alg: "HS256" })}.${b64url({
    sub,
    exp: Math.floor(Date.now() / 1000) + expInSeconds,
  })}.sig`;

const currentUser = {
  id: 1,
  email: "a@b.c",
  auth0_id: "",
  avatar: "",
  name: "Test",
  is_admin: false,
  impersonator: null,
};

let ctx: JWTContextType;
const Capture = () => {
  ctx = useAuth();
  return null;
};

const renderProvider = () =>
  render(
    <JWTProvider>
      <Capture />
    </JWTProvider>,
  );

beforeEach(() => {
  localStorage.clear();
  jest.clearAllMocks();
});

describe("isTokenExpired", () => {
  it("reads exp from the payload with a skew", () => {
    expect(isTokenExpired(makeToken(3600))).toBe(false);
    expect(isTokenExpired(makeToken(30))).toBe(true); // inside the 60s skew
    expect(isTokenExpired(makeToken(-10))).toBe(true);
  });

  it("treats unreadable tokens as valid (server decides)", () => {
    expect(isTokenExpired("not-a-jwt")).toBe(false);
  });
});

describe("JWTProvider", () => {
  it("stays loading until the stored session is restored", async () => {
    localStorage.setItem("token", makeToken(3600));
    mockedGetCurrentUser.mockResolvedValue({ data: currentUser, error: null, status: 200 });

    renderProvider();
    expect(ctx.loading).toBe(true);
    expect(ctx.isAuthenticated).toBe(false);

    await waitFor(() => expect(ctx.loading).toBe(false));
    expect(ctx.isAuthenticated).toBe(true);
    expect(mockedGet).not.toHaveBeenCalled(); // no check-token-validity / refresh
  });

  it("refreshes an expired token on start, then loads the user", async () => {
    const fresh = makeToken(3600, "fresh");
    localStorage.setItem("token", makeToken(-100));
    mockedGet.mockResolvedValue({ data: { token: fresh } });
    mockedGetCurrentUser.mockResolvedValue({ data: currentUser, error: null, status: 200 });

    renderProvider();
    await waitFor(() => expect(ctx.loading).toBe(false));

    expect(ctx.isAuthenticated).toBe(true);
    expect(localStorage.getItem("token")).toBe(fresh);
    expect(mockedGetCurrentUser).toHaveBeenCalledWith({ accessToken: fresh });
  });

  it("refreshes after a 401 on start and clears the session if refresh fails", async () => {
    localStorage.setItem("token", makeToken(3600));
    mockedGetCurrentUser.mockResolvedValue({ data: null, error: { message: "x" }, status: 401 });
    mockedGet.mockRejectedValue({ response: { status: 401, data: {} } });

    renderProvider();
    await waitFor(() => expect(ctx.loading).toBe(false));

    expect(mockedGet).toHaveBeenCalledTimes(1);
    expect(ctx.isAuthenticated).toBe(false);
    expect(localStorage.getItem("token")).toBeNull();
  });

  it("shares a single refresh between parallel callers and is stable", async () => {
    mockedGetCurrentUser.mockResolvedValue({ data: currentUser, error: null, status: 200 });
    renderProvider();
    await waitFor(() => expect(ctx.loading).toBe(false));
    const first = ctx.getAccessTokenSilently;

    const fresh = makeToken(3600, "fresh");
    localStorage.setItem("token", makeToken(-100));
    let resolveRefresh: (v: unknown) => void = () => {};
    mockedGet.mockReturnValue(new Promise((r) => (resolveRefresh = r)));

    let tokens: string[] = [];
    await act(async () => {
      const all = Promise.all(
        Array.from({ length: 5 }, () => ctx.getAccessTokenSilently()),
      );
      resolveRefresh({ data: { token: fresh } });
      tokens = await all;
    });

    expect(mockedGet).toHaveBeenCalledTimes(1);
    expect(tokens).toEqual(Array(5).fill(fresh));
    expect(ctx.getAccessTokenSilently).toBe(first);
  });
});
