<?php

namespace D3Creative\BotsVsPeople\Ingest;

/**
 * One request, from either source, before it's classified. Holds no IP
 * address: the visitor is a daily-salted hash, and the IP is only used in
 * memory to check a claimed bot's ranges.
 */
final class Hit
{
    /**
     * @param  int  $time  Unix timestamp
     * @param  string  $path  Path without the query string
     * @param  string  $visitor  Visitor::hash() of IP and user agent
     * @param  bool|null  $browserSignals  Middleware only: the request carried the headers
     *                                     real browsers send. Null when unknown (log source).
     * @param  bool|null  $inRanges  For a bot that claims a verifiable operator: true when the
     *                               IP is inside its published ranges, false when outside,
     *                               null when not checked or no ranges are available.
     */
    public function __construct(
        public readonly int $time,
        public readonly string $method,
        public readonly string $path,
        public readonly int $status,
        public readonly string $userAgent,
        public readonly string $visitor,
        public readonly ?bool $browserSignals = null,
        public readonly ?bool $inRanges = null,
    ) {}

    public function isAsset(): bool
    {
        return Paths::isAsset($this->path);
    }

    /**
     * A successful CSS, JavaScript, font or image request: what a real
     * browser fetches after a page, and a plain HTTP client doesn't.
     */
    public function isBrowserEvidence(): bool
    {
        return $this->status < 400 && Paths::isEvidenceAsset($this->path);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            't' => $this->time,
            'm' => $this->method,
            'p' => $this->path,
            's' => $this->status,
            'u' => $this->userAgent,
            'v' => $this->visitor,
            'b' => $this->browserSignals,
            'r' => $this->inRanges,
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function fromArray(array $row): ?self
    {
        if (! isset($row['t'], $row['p'], $row['v'])) {
            return null;
        }

        return new self(
            (int) $row['t'],
            (string) ($row['m'] ?? 'GET'),
            (string) $row['p'],
            (int) ($row['s'] ?? 200),
            (string) ($row['u'] ?? ''),
            (string) $row['v'],
            isset($row['b']) ? (bool) $row['b'] : null,
            isset($row['r']) ? (bool) $row['r'] : null,
        );
    }
}
