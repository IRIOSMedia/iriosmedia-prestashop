<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop\Feed;

use IriosMedia\PrestaShop\Dates;

/**
 * Paging of the sync API, the same as every IRIOS Media integration: rows ordered by their change date and id; a page
 * asks for rows changed after updated_since (ISO 8601) or after a cursor (opaque, from the previous page's
 * next_cursor), which wins. next_cursor is null on the last page.
 */
class Paging
{
    const DEFAULT_LIMIT = 100;

    const MAX_LIMIT = 500;

    /** @var string|null database date to continue after */
    public $since;

    /** @var int id to continue after, at that date */
    public $afterId = 0;

    /** @var int */
    public $limit;

    /**
     * @param array<string, mixed> $params the request's query parameters
     *
     * @throws \InvalidArgumentException a cursor or date that cannot be read
     */
    public static function fromParams(array $params, string $timezone): self
    {
        $paging = new self();
        $limit = isset($params['limit']) && is_numeric($params['limit']) ? (int) $params['limit'] : self::DEFAULT_LIMIT;
        $paging->limit = max(1, min(self::MAX_LIMIT, $limit));
        $cursor = isset($params['cursor']) && is_string($params['cursor']) ? trim($params['cursor']) : '';
        $since = isset($params['updated_since']) && is_string($params['updated_since']) ? trim($params['updated_since']) : '';
        if ($cursor !== '') {
            $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
            if ($decoded === false || preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\|(\d+)$/', $decoded, $m) !== 1) {
                throw new \InvalidArgumentException('Invalid cursor.');
            }
            $paging->since = $m[1];
            $paging->afterId = (int) $m[2];
        } elseif ($since !== '') {
            $date = Dates::fromIso($since, $timezone);
            if ($date === null) {
                throw new \InvalidArgumentException('Invalid updated_since: use ISO 8601.');
            }
            // Strictly after the second before: rows changed at that very second are included
            $paging->since = (new \DateTimeImmutable($date))->modify('-1 second')->format('Y-m-d H:i:s');
            $paging->afterId = PHP_INT_MAX;
        }

        return $paging;
    }

    /** SQL condition "after the position" on a date and an id expression; '1' without a position. */
    public function where(string $date, string $id): string
    {
        if ($this->since === null) {
            return '1';
        }
        $since = '\'' . pSQL($this->since) . '\'';
        $after = $this->afterId === PHP_INT_MAX ? '18446744073709551615' : (string) (int) $this->afterId;

        return '(' . $date . ' > ' . $since . ' OR (' . $date . ' = ' . $since . ' AND ' . $id . ' > ' . $after . '))';
    }

    public static function cursor(string $date, int $id): string
    {
        return rtrim(strtr(base64_encode($date . '|' . $id), '+/', '-_'), '=');
    }

    /**
     * The page: the first `limit` rows, and the cursor after the last of them when there are more.
     *
     * @param list<array<string, mixed>> $rows up to limit + 1 rows, with the date and id keys
     *
     * @return array{0: list<array<string, mixed>>, 1: ?string}
     */
    public function page(array $rows, string $dateKey, string $idKey): array
    {
        $page = array_slice($rows, 0, $this->limit);
        $last = end($page);
        $next = count($rows) > $this->limit && $last ? self::cursor((string) $last[$dateKey], (int) $last[$idKey]) : null;

        return [$page, $next];
    }

    /** Money as the sync API gives it: a string with two decimals. */
    public static function money($value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
