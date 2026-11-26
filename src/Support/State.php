<?php

namespace D3Creative\BotsVsPeople\Support;

/**
 * Small bits of bookkeeping: when things last ran, how far into each log
 * file we've read, and problems worth showing in the Control Panel.
 */
final class State
{
    public static function file(): string
    {
        return Storage::base('state.json');
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        return Storage::readJson(self::file());
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return data_get(self::all(), $key, $default);
    }

    /**
     * Read-modify-write under the state lock.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    public static function update(callable $change): void
    {
        Storage::withLock('state', function () use ($change) {
            $state = Storage::readJsonForWrite(self::file());
            Storage::writeJson(self::file(), $change($state));
        });
    }

    public static function put(string $key, mixed $value): void
    {
        self::update(function (array $state) use ($key, $value) {
            data_set($state, $key, $value);

            return $state;
        });
    }
}
