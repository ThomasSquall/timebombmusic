#!/usr/bin/env python3
"""Ask Cloudways to pull the deploy-backend branch into the application.

Uses the Cloudways API v1:
  POST /git/pull  {server_id, app_id, branch_name, deploy_path?}  (Bearer auth)
then, when the pull answers with an operation id, polls GET /operation/{id}
until the operation completes.

Authentication, from environment variables (GitHub secrets):
  CLOUDWAYS_ACCESS_TOKEN  a Cloudways Access Token (API Integration > Create
                          Access Token), sent directly as the Bearer token.
  Legacy fallback (API keys reached end of life on 2026-10-15):
  CLOUDWAYS_EMAIL + CLOUDWAYS_API_KEY, exchanged at POST /oauth/access_token.

Other configuration: CLOUDWAYS_SERVER_ID, CLOUDWAYS_APP_ID,
  CLOUDWAYS_BRANCH (default: deploy-backend), CLOUDWAYS_DEPLOY_PATH (optional).

If the credentials are missing the script prints a warning and exits 0, so the
workflow keeps working until the secrets are configured. Nothing secret is ever
printed: responses are summarised, never dumped.
"""

from __future__ import annotations

import json
import os
import sys
import time
import urllib.error
import urllib.request

API = "https://api.cloudways.com/api/v1"
POLL_INTERVAL_S = 5
POLL_TIMEOUT_S = 300
FALLBACK_WAIT_S = 30


def request(method: str, path: str, body: dict | None = None, token: str | None = None) -> tuple[int, dict]:
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(f"{API}{path}", data=data, method=method)
    req.add_header("Accept", "application/json")
    if data is not None:
        req.add_header("Content-Type", "application/json")
    if token:
        req.add_header("Authorization", f"Bearer {token}")

    try:
        with urllib.request.urlopen(req, timeout=60) as res:
            status, raw = res.status, res.read()
    except urllib.error.HTTPError as err:
        status, raw = err.code, err.read()
    except urllib.error.URLError as err:
        print(f"::error::Cloudways API unreachable ({path}): {err.reason}")
        sys.exit(1)

    try:
        payload = json.loads(raw.decode() or "{}")
    except ValueError:
        payload = {}

    return status, payload if isinstance(payload, dict) else {}


def error_text(payload: dict) -> str:
    for key in ("error_description", "message", "error"):
        value = payload.get(key)
        if isinstance(value, str) and value:
            return value
    return "no details"


def completed(operation: dict) -> bool:
    return str(operation.get("is_completed", "")).strip().lower() in {"1", "true"}


def legacy_token(email: str, api_key: str) -> str | None:
    status, payload = request("POST", "/oauth/access_token", {"email": email, "api_key": api_key})
    token = payload.get("access_token")
    if status != 200 or not token:
        print(f"::error::Cloudways authentication failed (HTTP {status}): {error_text(payload)}")
        return None
    return token


def main() -> int:
    access_token = os.environ.get("CLOUDWAYS_ACCESS_TOKEN", "").strip()
    email = os.environ.get("CLOUDWAYS_EMAIL", "").strip()
    api_key = os.environ.get("CLOUDWAYS_API_KEY", "").strip()
    server_id = os.environ.get("CLOUDWAYS_SERVER_ID", "").strip()
    app_id = os.environ.get("CLOUDWAYS_APP_ID", "").strip()
    branch = os.environ.get("CLOUDWAYS_BRANCH", "").strip() or "deploy-backend"
    deploy_path = os.environ.get("CLOUDWAYS_DEPLOY_PATH", "").strip()

    has_credentials = bool(access_token) or bool(email and api_key)
    missing = [
        name
        for name, value in (
            ("CLOUDWAYS_ACCESS_TOKEN", has_credentials),
            ("CLOUDWAYS_SERVER_ID", server_id),
            ("CLOUDWAYS_APP_ID", app_id),
        )
        if not value
    ]
    if missing:
        print(
            "::warning::Cloudways pull skipped: missing secrets "
            + ", ".join(missing)
            + ". Pull the branch from the Cloudways panel (Deployment via Git)."
        )
        return 0

    token = access_token or legacy_token(email, api_key)
    if not token:
        return 1
    print(f"::add-mask::{token}")

    body = {"server_id": server_id, "app_id": app_id, "branch_name": branch}
    if deploy_path:
        body["deploy_path"] = deploy_path

    status, payload = request("POST", "/git/pull", body, token)
    if status in (401, 403):
        print(
            f"::error::Cloudways refused the git pull (HTTP {status}): {error_text(payload)}. "
            "Check that the Access Token is not expired and includes the Git pull endpoint."
        )
        return 1
    if status != 200 or payload.get("status") is False:
        print(f"::error::Cloudways git pull was rejected (HTTP {status}): {error_text(payload)}")
        return 1

    operation_id = payload.get("operation_id")
    print(f"Cloudways git pull of '{branch}' started.")

    if not operation_id:
        print(f"No operation id returned; waiting {FALLBACK_WAIT_S}s for the pull to finish.")
        time.sleep(FALLBACK_WAIT_S)
        return 0

    deadline = time.monotonic() + POLL_TIMEOUT_S
    while time.monotonic() < deadline:
        time.sleep(POLL_INTERVAL_S)
        status, payload = request("GET", f"/operation/{operation_id}", token=token)
        operation = payload.get("operation") if isinstance(payload.get("operation"), dict) else None

        if status != 200 or operation is None:
            print(
                f"::warning::Could not read the pull status (HTTP {status}); "
                f"waiting {FALLBACK_WAIT_S}s instead."
            )
            time.sleep(FALLBACK_WAIT_S)
            return 0

        if completed(operation):
            if str(operation.get("status", "")).strip().lower() in {"failed", "error", "0"}:
                print(f"::error::Cloudways git pull failed: {error_text(operation)}")
                return 1
            print("Cloudways git pull completed.")
            return 0

    print(f"::error::Cloudways git pull did not finish within {POLL_TIMEOUT_S}s.")
    return 1


if __name__ == "__main__":
    sys.exit(main())
