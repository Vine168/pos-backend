<?php

declare(strict_types=1);

namespace App\Data\Pos;

/**
 * A manager approving an action on the spot by entering their PIN.
 */
final readonly class ApprovalInput
{
    public function __construct(public int $staffId, public string $pin) {}

    /** @param  array<string, mixed>|null  $data */
    public static function fromArray(?array $data): ?self
    {
        if ($data === null || ! isset($data['staff_id'], $data['pin'])) {
            return null;
        }

        return new self((int) $data['staff_id'], (string) $data['pin']);
    }

    /** @return array<string, mixed> */
    public static function rules(string $prefix = 'approval'): array
    {
        return [
            $prefix => ['nullable', 'array'],
            "{$prefix}.staff_id" => ["required_with:{$prefix}", 'integer'],
            "{$prefix}.pin" => ["required_with:{$prefix}", 'string', 'regex:/^\d{4,6}$/'],
        ];
    }
}
