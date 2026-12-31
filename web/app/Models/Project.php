<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Dbsnag\Address;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A database and the test copy made from it.
 *
 * @phpstan-type Place array{kind?: 'mysql'|'postgres', host: string, port: int, database: string, user: string, password: string}
 *
 * @property int $id
 * @property string $name
 * @property Place $source
 * @property Place $target
 * @property array<string, mixed> $settings what stands in a dbsnag.json
 * @property array<string, mixed>|null $scan the last report about the source
 * @property CarbonImmutable|null $scanned_at
 */
#[Fillable(['name', 'source', 'target'])]
#[Hidden(['source', 'target'])]
final class Project extends Model
{
    /** @var array<string, string> */
    protected $attributes = ['settings' => '{}'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['source' => 'encrypted:array', 'target' => 'encrypted:array', 'settings' => 'array', 'scan' => 'array', 'scanned_at' => 'immutable_datetime'];
    }

    /** @return HasMany<Run, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(Run::class)->latest('id');
    }

    /** @return HasOne<Run, $this> */
    public function lastRun(): HasOne
    {
        return $this->hasOne(Run::class)->latestOfMany();
    }

    /** @param Place $place */
    private static function isPostgres(array $place): bool
    {
        // Those saved before there was a choice are MySQL.
        return ($place['kind'] ?? 'mysql') === 'postgres';
    }

    /** @param Place $place */
    public static function address(array $place): Address
    {
        return new Address($place['host'], $place['port'], $place['database'], $place['user'], $place['password'], self::isPostgres($place));
    }

    /** @param Place $place */
    public static function url(array $place): string
    {
        $host = str_contains($place['host'], ':') ? "[{$place['host']}]" : $place['host'];

        return (self::isPostgres($place) ? 'postgres' : 'mysql').'://'.rawurlencode($place['user']).':'.rawurlencode($place['password'])."@$host:{$place['port']}/".rawurlencode($place['database']);
    }

    /**
     * For the browser: without the password.
     *
     * @param  Place  $place
     * @return array{kind: string, host: string, port: int, database: string, user: string, hasPassword: bool}
     */
    public static function shown(array $place): array
    {
        return ['kind' => self::isPostgres($place) ? 'postgres' : 'mysql', 'host' => $place['host'], 'port' => $place['port'], 'database' => $place['database'], 'user' => $place['user'], 'hasPassword' => $place['password'] !== ''];
    }
}
