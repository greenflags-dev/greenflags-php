<?php

declare(strict_types=1);

namespace GreenFlags\Tests;

use GreenFlags\Rollout;
use PHPUnit\Framework\TestCase;

final class RolloutTest extends TestCase
{
    /** @return array{vectors: list<array<string, mixed>>, variantVectors: list<array<string, mixed>>} */
    private static function loadVectors(): array
    {
        $raw = \file_get_contents(__DIR__ . '/../../rollout-test-vectors.json');
        self::assertNotFalse($raw);

        /** @var array{vectors: list<array<string, mixed>>, variantVectors: list<array<string, mixed>>} $data */
        $data = \json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        return $data;
    }

    public function testBucketConformance(): void
    {
        $data = self::loadVectors();
        self::assertGreaterThanOrEqual(20, \count($data['vectors']));

        foreach ($data['vectors'] as $vector) {
            self::assertSame(
                $vector['bucket'],
                Rollout::bucket($vector['flagKey'], $vector['userKey']),
                \sprintf('bucket(%s, %s)', $vector['flagKey'], $vector['userKey']),
            );
        }
    }

    public function testInclusionBoundaries(): void
    {
        $data = self::loadVectors();

        foreach ($data['vectors'] as $vector) {
            self::assertFalse(Rollout::isIncluded($vector['flagKey'], $vector['userKey'], 0));
            self::assertTrue(Rollout::isIncluded($vector['flagKey'], $vector['userKey'], 100));
            self::assertFalse(Rollout::isIncluded($vector['flagKey'], $vector['userKey'], $vector['bucket']));
            self::assertTrue(Rollout::isIncluded($vector['flagKey'], $vector['userKey'], $vector['bucket'] + 1));
        }
    }

    public function testAssignVariantConformance(): void
    {
        $data = self::loadVectors();
        self::assertGreaterThanOrEqual(8, \count($data['variantVectors']));

        foreach ($data['variantVectors'] as $index => $vector) {
            $variants = [];
            foreach ($vector['variants'] as $variant) {
                $variants[] = ['name' => $variant['name'], 'weight' => $variant['weight']];
            }

            self::assertSame(
                $vector['assigned'],
                Rollout::assignVariant($vector['flagKey'], $vector['userKey'], $variants),
                \sprintf('variant vector %d', $index),
            );
        }
    }

    public function testAssignVariantInputOrderIndependent(): void
    {
        $forward = Rollout::assignVariant('checkout-theme', 'user-2', [
            ['name' => 'A', 'weight' => 30],
            ['name' => 'B', 'weight' => 70],
        ]);
        $reversed = Rollout::assignVariant('checkout-theme', 'user-2', [
            ['name' => 'B', 'weight' => 70],
            ['name' => 'A', 'weight' => 30],
        ]);

        self::assertSame($forward, $reversed);
        self::assertNull(Rollout::assignVariant('any', 'user', []));
    }
}
