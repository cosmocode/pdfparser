<?php

/**
 * @file This file is part of the PdfParser library.
 *
 * @author  Konrad Abicht <k.abicht@gmail.com>
 *
 * @date    2020-12-15
 *
 * @license LGPLv3
 *
 * @url     <https://github.com/smalot/pdfparser>
 *
 *  PdfParser is a pdf library written in PHP, extraction oriented.
 *  Copyright (C) 2017 - Sébastien MALOT <sebastien@malot.fr>
 *
 *  This program is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU Lesser General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU Lesser General Public License for more details.
 *
 *  You should have received a copy of the GNU Lesser General Public License
 *  along with this program.
 *  If not, see <http://www.pdfparser.org/sites/default/LICENSE.txt>.
 */

namespace PHPUnitTests\Unit;

use PHPUnitTests\TestCase;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Exception\MemoryLimitException;

class ConfigTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = new Config();
    }

    /**
     * Tests setter and getter for font space limit.
     */
    public function testFontSpaceLimitSetterGetter(): void
    {
        $this->assertEquals(-50, $this->fixture->getFontSpaceLimit());

        $this->fixture->setFontSpaceLimit(1);
        $this->assertEquals(1, $this->fixture->getFontSpaceLimit());
    }

    /**
     * Tests setter and getter for horizontal offset.
     */
    public function testHorizontalOffsetSetterGetter()
    {
        $this->assertEquals(' ', $this->fixture->getHorizontalOffset());

        $this->fixture->setHorizontalOffset('	');
        $this->assertEquals('	', $this->fixture->getHorizontalOffset());
    }

    /**
     * Tests setter and getter for retaining of raw image data.
     */
    public function testRetainImageContentSetterGetter(): void
    {
        $this->assertTrue($this->fixture->getRetainImageContent());

        $this->fixture->setRetainImageContent(false);
        $this->assertFalse($this->fixture->getRetainImageContent());
    }

    /**
     * Tests setter and getter for content spooling.
     */
    public function testContentSpoolingSetterGetter(): void
    {
        $this->assertFalse($this->fixture->getContentSpooling());

        $this->fixture->setContentSpooling(true);
        $this->assertTrue($this->fixture->getContentSpooling());
    }

    /**
     * Tests setter and getter for the memory limit headroom percentage.
     */
    public function testMemoryLimitHeadroomPercentSetterGetter(): void
    {
        // disabled (opt-in) by default
        $this->assertEquals(0, $this->fixture->getMemoryLimitHeadroomPercent());

        $this->fixture->setMemoryLimitHeadroomPercent(10);
        $this->assertEquals(10, $this->fixture->getMemoryLimitHeadroomPercent());

        // boundaries are accepted
        $this->fixture->setMemoryLimitHeadroomPercent(0);
        $this->assertEquals(0, $this->fixture->getMemoryLimitHeadroomPercent());
        $this->fixture->setMemoryLimitHeadroomPercent(100);
        $this->assertEquals(100, $this->fixture->getMemoryLimitHeadroomPercent());
    }

    public function testMemoryLimitHeadroomPercentRejectsTooLow(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->fixture->setMemoryLimitHeadroomPercent(-1);
    }

    public function testMemoryLimitHeadroomPercentRejectsTooHigh(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->fixture->setMemoryLimitHeadroomPercent(101);
    }

    /**
     * @dataProvider provideMemoryLimitStrings
     */
    public function testParseMemoryLimitString(string $value, int $expected): void
    {
        $this->assertEquals($expected, Config::parseMemoryLimitString($value));
    }

    public static function provideMemoryLimitStrings(): array
    {
        return [
            'plain bytes' => ['1048576', 1048576],
            'kilobytes' => ['256K', 256 * 1024],
            'megabytes' => ['128M', 128 * 1024 * 1024],
            'gigabytes' => ['2G', 2 * 1024 * 1024 * 1024],
            'lowercase suffix' => ['64m', 64 * 1024 * 1024],
            'whitespace' => [' 32M ', 32 * 1024 * 1024],
            'unlimited' => ['-1', -1],
            'empty' => ['', -1],
            'garbage' => ['not-a-number', -1],
        ];
    }

    /**
     * The guard is disabled by default, so it must never throw.
     */
    public function testCheckMemoryUsageDisabledByDefault(): void
    {
        // headroom percent left at default 0 (disabled)
        $this->fixture->checkMemoryUsage();

        $this->expectNotToPerformAssertions();
    }

    /**
     * With the guard enabled at 100% headroom the threshold is 0, so current
     * usage always exceeds it and the exception is thrown.
     */
    public function testCheckMemoryUsageThrowsWhenHeadroomReached(): void
    {
        $this->fixture->setMemoryLimitHeadroomPercent(100);

        $this->expectException(MemoryLimitException::class);
        $this->withMemoryLimit($this->finiteMemoryLimitAboveUsage(), function () {
            $this->fixture->checkMemoryUsage();
        });
    }

    /**
     * With plenty of headroom, current usage stays well below the threshold and
     * no exception is thrown even though the guard is enabled.
     */
    public function testCheckMemoryUsageDoesNotThrowBelowThreshold(): void
    {
        $this->fixture->setMemoryLimitHeadroomPercent(1);

        $this->withMemoryLimit($this->finiteMemoryLimitAboveUsage(), function () {
            $this->fixture->checkMemoryUsage();
        });

        $this->expectNotToPerformAssertions();
    }

    /**
     * When no finite limit can be determined (memory_limit = -1) the guard is a
     * no-op, even if it is enabled.
     */
    public function testCheckMemoryUsageIsNoopWhenLimitUnlimited(): void
    {
        $this->fixture->setMemoryLimitHeadroomPercent(50);

        $this->withMemoryLimit('-1', function () {
            $this->fixture->checkMemoryUsage();
        });

        $this->expectNotToPerformAssertions();
    }

    /**
     * 0 (= "no limit") is returned when the guard is disabled.
     */
    public function testGetRemainingHeadroomIsZeroWhenDisabled(): void
    {
        // headroom percent left at default 0 (disabled)
        $this->assertEquals(0, $this->fixture->getRemainingHeadroom());
    }

    /**
     * With the guard enabled and plenty of room, a sizeable positive headroom is
     * reported.
     */
    public function testGetRemainingHeadroomIsPositiveWhenEnabledWithRoom(): void
    {
        $this->fixture->setMemoryLimitHeadroomPercent(1);

        $this->withMemoryLimit($this->finiteMemoryLimitAboveUsage(), function () {
            $this->assertGreaterThan(0, $this->fixture->getRemainingHeadroom());
        });
    }

    /**
     * Once usage is already beyond the threshold (100% headroom => threshold 0),
     * headroom collapses to the tightest possible value (1) rather than 0, so
     * callers keep treating it as a hard cap instead of "unlimited".
     */
    public function testGetRemainingHeadroomIsOneWhenExhausted(): void
    {
        $this->fixture->setMemoryLimitHeadroomPercent(100);

        $this->withMemoryLimit($this->finiteMemoryLimitAboveUsage(), function () {
            $this->assertEquals(1, $this->fixture->getRemainingHeadroom());
        });
    }

    /**
     * When the guard is disabled the effective decode limit is just the
     * configured decode limit (no headroom is mixed in).
     */
    public function testGetEffectiveDecodeMemoryLimitWithGuardDisabled(): void
    {
        $this->assertEquals(0, $this->fixture->getEffectiveDecodeMemoryLimit());

        $this->fixture->setDecodeMemoryLimit(100);
        $this->assertEquals(100, $this->fixture->getEffectiveDecodeMemoryLimit());
    }

    /**
     * With the guard enabled and no configured decode limit, the budget is the
     * remaining headroom (here exhausted to 1 via 100% headroom).
     */
    public function testGetEffectiveDecodeMemoryLimitIsHeadroomWhenNoConfiguredLimit(): void
    {
        $this->fixture->setMemoryLimitHeadroomPercent(100);

        $this->withMemoryLimit($this->finiteMemoryLimitAboveUsage(), function () {
            $this->assertEquals(1, $this->fixture->getEffectiveDecodeMemoryLimit());
        });
    }

    /**
     * A configured decode limit tighter than the headroom wins, and the returned
     * value equals it (i.e. it was not tightened by the guard).
     */
    public function testGetEffectiveDecodeMemoryLimitKeepsTighterConfiguredLimit(): void
    {
        $this->fixture->setMemoryLimitHeadroomPercent(1);
        $this->fixture->setDecodeMemoryLimit(100);

        $this->withMemoryLimit($this->finiteMemoryLimitAboveUsage(), function () {
            $this->assertEquals(100, $this->fixture->getEffectiveDecodeMemoryLimit());
        });
    }
}
