<?php

namespace App\Auth;

/**
 * Profile picture of an OIDC account: the provider's `picture` claim (scope `profile`; Pocket ID sends
 * `<issuer>/api/users/<sub>/profile-picture.png`, managed in the AccountManager).
 *
 * Only an https:// URL on the host of the configured issuer (AUTH_OIDC_ISSUER) is kept, so the provider
 * cannot make browsers load arbitrary third-party URLs. The browser loads it directly; nothing is stored
 * or fetched on the server.
 */
class OidcAvatar
{
    public const int MAX_LENGTH = 2048;

    /**
     * @param  array<string, mixed>  $claims
     */
    public static function fromClaims(array $claims): ?string
    {
        $picture = $claims['picture'] ?? null;

        return is_string($picture) ? self::accept($picture) : null;
    }

    public static function accept(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '' || strlen($url) > self::MAX_LENGTH || preg_match('/[\s\x00-\x1F\x7F]/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        $issuerHost = self::issuerHost();

        if ($parts === false || $issuerHost === null
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass'])
            || strtolower($parts['host'] ?? '') !== $issuerHost) {
            return null;
        }

        return $url;
    }

    private static function issuerHost(): ?string
    {
        $issuer = config('services.oidc.base_url');
        $host = is_string($issuer) ? parse_url($issuer, PHP_URL_HOST) : null;

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }
}
