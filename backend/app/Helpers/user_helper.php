<?php

/*
 * Helpers around the authenticated API user.
 *
 * Everything here goes through the "api" JWT guard, so the token signature,
 * expiry and blacklist are always verified. Never decode the bearer token by
 * hand: an unverified payload can be forged by anyone.
 */

/**
 * Verified JWT payload of the current request as an array ([] when the
 * request carries no valid token).
 */
function get_jwt_payload(): array {
    try {
        if (!auth('api')->check()) {
            return [];
        }

        return auth('api')->payload()->toArray();
    } catch (\Throwable $e) {
        return [];
    }
}

function get_user_id() {
    $user = get_user_by_auth_header();

    return $user?->getKey();
}

function get_impersonator_id() {
    try {
        if (!auth('api')->check()) {
            return null;
        }

        return auth('api')->payload()->get('impersonator_id');
    } catch (\Throwable $e) {
        return null;
    }
}

/**
 * The user authenticated by a verified JWT, or null.
 *
 * @return \App\Models\User|null
 */
function get_user_by_auth_header() {
    try {
        return auth('api')->user();
    } catch (\Throwable $e) {
        return null;
    }
}
