<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop\Http;

/**
 * Answers of the module's storefront endpoints: JSON, never cached (END-1), and only for the shop's own pages
 * (END-2).
 */
class Json
{
    /**
     * @param array<string, mixed> $body
     */
    public static function send(array $body, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex');
        header('X-Content-Type-Options: nosniff');
        echo self::encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * JSON with floats as short as they can be (19.12, not 19.120000000000001): PrestaShop raises PHP's precision,
     * which json_encode would otherwise follow.
     *
     * @param mixed $value
     */
    public static function encode($value, int $flags = 0): string
    {
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        try {
            return (string) json_encode($value, $flags);
        } finally {
            ini_set('serialize_precision', (string) $precision);
        }
    }

    /**
     * A request sent by a page of this shop: its Origin (or, without one, its Referer) is the shop's host. Stops a
     * page of another site from making the visitor's browser send it.
     */
    public static function fromThisShop(string $shopHost): bool
    {
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : '';
        if ($origin === '' || $origin === 'null') {
            $origin = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
        }
        $host = (string) parse_url($origin, PHP_URL_HOST);

        return $host !== '' && strcasecmp($host, $shopHost) === 0;
    }
}
