<?php

declare(strict_types=1);

namespace GreenFlags;

/**
 * Deterministic rollout bucketing. Canonical algorithm:
 * docs/rollout-hash-spec.md (repo root). Must stay byte-identical to every
 * other GreenFlags evaluator — conformance vectors live in
 * sdks/rollout-test-vectors.json.
 */
final class Rollout
{
    private const FNV_OFFSET_BASIS = 0x811C9DC5;
    private const FNV_PRIME = 16777619;

    private static function fnv1a32(string $input): int
    {
        $hash = self::FNV_OFFSET_BASIS;
        $length = \strlen($input);
        // PHP strings are byte arrays: iterating bytes IS UTF-8 iteration.
        for ($i = 0; $i < $length; $i++) {
            $hash ^= \ord($input[$i]);
            // Mask after multiply: PHP ints are 64-bit, wrap mod 2^32 per spec.
            $hash = ($hash * self::FNV_PRIME) & 0xFFFFFFFF;
        }

        return $hash;
    }

    /**
     * Bucket (0-99) a user falls into for a given flag. Stable for the same
     * flagKey + userKey pair across every GreenFlags SDK and the server.
     */
    public static function bucket(string $flagKey, string $userKey): int
    {
        return self::fnv1a32($flagKey . ':' . $userKey) % 100;
    }

    public static function isIncluded(string $flagKey, string $userKey, int $percentage): bool
    {
        return self::bucket($flagKey, $userKey) < $percentage;
    }

    /**
     * Assign a user to a weighted variant: cumulative ranges over the 0-99
     * bucket, variants sorted by name (UTF-8 byte order — PHP's strcmp).
     * Returns the variant name, or null when the bucket falls beyond the
     * total weight (base value applies).
     *
     * @param list<array{name: string, weight: int}> $variants
     */
    public static function assignVariant(string $flagKey, string $userKey, array $variants): ?string
    {
        $sorted = $variants;
        \usort($sorted, static fn (array $a, array $b): int => \strcmp($a['name'], $b['name']));

        $bucket = self::bucket($flagKey, $userKey);
        $cumulative = 0;
        foreach ($sorted as $variant) {
            $cumulative += $variant['weight'];
            if ($bucket < $cumulative) {
                return $variant['name'];
            }
        }

        return null;
    }
}
