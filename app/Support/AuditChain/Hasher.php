<?php

declare(strict_types=1);

namespace App\Support\AuditChain;

use DateTimeInterface;
use Illuminate\Support\Facades\Date;

/**
 * Hashes one audit row onto the hash of the row before it.
 *
 * Known limit: the causer is deliberately not hashed. DeleteAccount nulls
 * causer_type and causer_id on every row a deleted user authored (GDPR
 * anonymisation), and hashing them would make that legal rewrite look like
 * tampering. A rewrite of who did something is not detected; a rewrite of
 * what was done is.
 */
final class Hasher
{
    public const string GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * @param  array<mixed>  $row  the activity_log columns, as stored
     */
    public function hash(string $previousHash, array $row): string
    {
        return hash('sha256', $previousHash."\n".$this->canonicalJson($this->fields($row)));
    }

    /**
     * @param  array<mixed>  $row
     * @return array<string, mixed>
     */
    public function fields(array $row): array
    {
        return [
            'organization_id' => $this->nullableString($row['organization_id'] ?? null),
            'log_name' => $this->nullableString($row['log_name'] ?? null),
            'description' => $this->nullableString($row['description'] ?? null),
            'subject_type' => $this->nullableString($row['subject_type'] ?? null),
            'subject_id' => $this->nullableString($row['subject_id'] ?? null),
            'event' => $this->nullableString($row['event'] ?? null),
            'attribute_changes' => $this->decoded($row['attribute_changes'] ?? null),
            'properties' => $this->decoded($row['properties'] ?? null),
            'created_at' => $this->timestamp($row['created_at'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function canonicalJson(array $fields): string
    {
        return json_encode($this->sorted($fields), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    private function decoded(mixed $value): mixed
    {
        return is_string($value) ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : $value;
    }

    private function timestamp(mixed $value): ?string
    {
        $moment = match (true) {
            $value instanceof DateTimeInterface => Date::instance($value),
            is_string($value) => Date::parse($value),
            default => null,
        };

        return $moment?->utc()->format('Y-m-d\TH:i:s\Z');
    }

    private function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map($this->sorted(...), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
