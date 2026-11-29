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
  CLOUDWAYS_BRANCH (default: deploy-backend),
  CLOUDWAYS_DEPLOY_PATH (default: public_html/, the path set in the Cloudways panel).

If the credentials are missing the script prints a warning and exits 0, so the
workflow keeps working until the secrets are configured. Nothing secret is ever
printed: responses are summarised, never dumped.
"""

from __future__ import annotations

import json
import os
import re
import sys
import time
import urllib.error
import urllib.request

API = "https://api.cloudways.com/api/v1"
POLL_INTERVAL_S = 5
POLL_TIMEOUT_S = 600
FALLBACK_WAIT_S = 30


# A browser-like client name: Cloudflare in front of the Cloudways API rejects
# the default "Python-urllib/x.y" agent with a bare 403 HTML page.
USER_AGENT = "Mozilla/5.0 (compatible; deploy-script/1.0; +https://github.com/features/actions)"

# Values that must never appear in the logs, even inside an echoed response.
SECRETS: list[str] = []

# Summary of the last response, used to explain errors that carry no JSON.
LAST_RESPONSE: dict = {}


def request(method: str, path: str, body: dict | None = None, token: str | None = None) -> tuple[int, dict]:
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(f"{API}{path}", data=data, method=method)
    req.add_header("Accept", "application/json")
    req.add_header("User-Agent", USER_AGENT)
    if data is not None:
        req.add_header("Content-Type", "application/json")
    if token:
        req.add_header("Authorization", f"Bearer {token}")

    try:
        with urllib.request.urlopen(req, timeout=60) as res:
            status, raw, headers = res.status, res.read(), res.headers
    except urllib.error.HTTPError as err:
        status, raw, headers = err.code, err.read(), err.headers
    except urllib.error.URLError as err:
        print(f"::error::Cloudways API unreachable ({path}): {err.reason}")
        sys.exit(1)

    text = raw.decode("utf-8", errors="replace")
    LAST_RESPONSE.clear()
    LAST_RESPONSE.update(
        path=path,
        text=text,
        content_type=(headers.get("Content-Type") or "") if headers else "",
        cloudflare=bool(headers and (headers.get("CF-RAY") or "cloudflare" in (headers.get("Server") or "").lower())),
    )

    try:
        payload = json.loads(text or "{}")
    except ValueError:
        payload = {}

    return status, payload if isinstance(payload, dict) else {}


def redact(text: str) -> str:
    for secret in SECRETS:
        if secret:
            text = text.replace(secret, "***")
    return text


def response_snippet(limit: int = 300) -> str:
    """A short, secret-free, single-line view of the last response body."""
    text = LAST_RESPONSE.get("text", "")
    if "html" in LAST_RESPONSE.get("content_type", "").lower() or text.lstrip().startswith("<"):
        title = re.search(r"<title[^>]*>(.*?)</title>", text, re.I | re.S)
        text = "HTML page" + (f" \"{title.group(1).strip()}\"" if title else "")
    text = redact(" ".join(text.split()))
    return (text[:limit] + "…") if len(text) > limit else (text or "empty body")


def error_text(payload: dict) -> str:
    for key in ("error_description", "message", "error"):
        value = payload.get(key)
        if isinstance(value, str) and value:
            return redact(value)
    details = f"response: {response_snippet()}"
    if LAST_RESPONSE.get("cloudflare"):
        details += " [answered by Cloudflare in front of the API, not by Cloudways itself]"
    return details


FAILED_STATES = {"failed", "failure", "error", "errored", "cancelled", "canceled"}
DONE_STATES = {"completed", "complete", "success", "succeeded", "done", "finished"}


def state_of(operation: dict) -> str:
    return str(operation.get("status", "")).strip().lower()


def completed(operation: dict) -> bool:
    flag = str(operation.get("is_completed", "")).strip().lower() in {"1", "true", "-1"}
    return flag or state_of(operation) in DONE_STATES or state_of(operation) in FAILED_STATES


def completion_flag(operation: dict) -> str:
    return str(operation.get("is_completed", "")).strip().lower()


def failed(operation: dict) -> bool:
    # Cloudways marks a failed operation with is_completed=-1
    # (e.g. message "An unexpected error has occurred.").
    return (
        completion_flag(operation) == "-1"
        or state_of(operation) in FAILED_STATES
        or state_of(operation) == "0"
    )


def describe(operation: dict, limit: int = 400) -> str:
    """One redacted line with the operation's scalar fields, for the logs."""
    parts = []
    for key in sorted(operation):
        value = operation[key]
        if isinstance(value, (str, int, float, bool)) or value is None:
            parts.append(f"{key}={value}")
    text = redact(" ".join(", ".join(parts).split()))
    return (text[:limit] + "…") if len(text) > limit else (text or "no fields")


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
    deploy_path = os.environ.get("CLOUDWAYS_DEPLOY_PATH", "").strip() or "public_html/"

    SECRETS.extend([access_token, api_key, email])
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
    SECRETS.append(token)

    body = {"server_id": server_id, "app_id": app_id, "branch_name": branch}
    if deploy_path:
        body["deploy_path"] = deploy_path

    status, payload = request("POST", "/git/pull", body, token)
    if status in (401, 403):
        if not payload and LAST_RESPONSE.get("cloudflare"):
            hint = (
                "Cloudflare blocked the request before it reached Cloudways, so this is not "
                "a token problem: check the request's User-Agent / the runner's network."
            )
        else:
            hint = (
                "Check that the Access Token exists in Cloudways (API Integration), is not expired, "
                "includes the Git pull endpoint, and that CLOUDWAYS_SERVER_ID / CLOUDWAYS_APP_ID "
                "match the application."
            )
        print(f"::error::Cloudways refused the git pull (HTTP {status}): {error_text(payload)}. {hint}")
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
    last_seen = None
    operation = None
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

        summary = describe(operation)
        if summary != last_seen:
            print(f"Pull status: {summary}")
            last_seen = summary

        if completed(operation):
            if failed(operation):
                print(
                    f"::error::Cloudways git pull failed: {error_text(operation)} "
                    "Open the app's Deployment via Git page in Cloudways: the repository, SSH "
                    "deploy key, branch and deployment path must be configured there."
                )
                return 1
            print("Cloudways git pull completed.")
            return 0

    print(
        f"::error::Cloudways git pull did not finish within {POLL_TIMEOUT_S}s. "
        f"Last status: {describe(operation) if operation else 'unknown'}. "
        "Check the app's Deployment via Git page in Cloudways."
    )
    return 1


if __name__ == "__main__":
    sys.exit(main())
