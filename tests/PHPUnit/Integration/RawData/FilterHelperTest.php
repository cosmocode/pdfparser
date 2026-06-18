<?php

/**
 * @file This file is part of the PdfParser library.
 *
 * @author  Konrad Abicht <k.abicht@gmail.com>
 *
 * @date    2020-06-01
 *
 * @author  Sébastien MALOT <sebastien@malot.fr>
 *
 * @date    2017-01-03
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

namespace PHPUnitTests\Integration\RawData;

use PHPUnitTests\TestCase;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Exception\MemoryLimitException;
use Smalot\PdfParser\Parser;
use Smalot\PdfParser\RawData\FilterHelper;

class FilterHelperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = new FilterHelper();
    }

    /*
     * Tests for filter ASCII85Decode
     */

    public function testDecodeFilterASCII85Decode(): void
    {
        $compressed = '6Z6g\Eb0<5ARlp)FE2)5B)'; // = Compressed string
        $result = $this->fixture->decodeFilter('ASCII85Decode', $compressed);

        $this->assertEquals('Compressed string', $result);
    }

    public function testDecodeFilterASCII85DecodeInitSequence(): void
    {
        $compressed = '<~6Z6g\Eb0<5ARlp)FE2)5B)'; // = Compressed string
        $result = $this->fixture->decodeFilter('ASCII85Decode', $compressed);

        $this->assertEquals('Compressed string', $result);
    }

    public function testDecodeFilterASCII85DecodeEndSequence(): void
    {
        $compressed = '6Z6g\Eb0<5ARlp)FE2)5B)~>'; // = Compressed string
        $result = $this->fixture->decodeFilter('ASCII85Decode', $compressed);

        $this->assertEquals('Compressed string', $result);
    }

    public function testDecodeFilterASCII85DecodeSpecificEndSequence(): void
    {
        $compressed = '+^6b<~>'; // = 0x215B33C0 = "![3\xC0"
        $result = $this->fixture->decodeFilter('ASCII85Decode', $compressed);

        $this->assertEquals("\x21\x5B\x33\xC0", $result);
    }

    /*
     * Tests for filter ASCIIHexDecode
     */

    public function testDecodeFilterASCIIHexDecode(): void
    {
        $compressed = '43 6f 6d 70 72 65 73 73 65 64 20 73 74 72 69 6e 67'; // = Compressed string
        $result = $this->fixture->decodeFilter('ASCIIHexDecode', $compressed);

        $this->assertEquals('Compressed string', $result);
    }

    /*
     * Tests for filter FlateDecode
     */

    public function testDecodeFilterFlateDecode(): void
    {
        $compressed = gzcompress('Compress me', 9);
        $result = $this->fixture->decodeFilter('FlateDecode', $compressed);

        $this->assertEquals('Compress me', $result);
    }

    /**
     * How does function behave if an empty string was given.
     */
    public function testDecodeFilterFlateDecodeEmptyString(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('decodeFilterFlateDecode: invalid data');

        $this->fixture->decodeFilter('FlateDecode', '');
    }

    /**
     * How does function behave if an uncompressed string was given.
     */
    public function testDecodeFilterFlateDecodeUncompressedString(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('decodeFilterFlateDecode: invalid data');

        $this->fixture->decodeFilter('FlateDecode', 'something');
    }

    /**
     * How does function behave if compression checksum is CRC32 instead of Adler-32.
     * See: https://github.com/smalot/pdfparser/issues/592
     */
    public function testDecodeFilterFlateDecodeCRC32Checksum(): void
    {
        $document = (new Parser())->parseFile($this->rootDir.'/samples/bugs/Issue592.pdf');

        self::assertStringContainsString('Two Westbrook Corporate Center Suite 500', $document->getText());
    }

    /**
     * How does function behave if an unknown filter name was given.
     */
    public function testDecodeFilterUnknownFilter(): void
    {
        $result = $this->fixture->decodeFilter('a string '.rand(), 'something');
        $this->assertEquals('something', $result);
    }

    /**
     * A single oversized FlateDecode stream must abort with a
     * MemoryLimitException instead of being decoded (and risking an
     * out-of-memory fatal) when the memory guard is enabled.
     */
    public function testDecodeFilterFlateDecodeAbortsOnInsufficientHeadroom(): void
    {
        $config = new Config();
        // 100% headroom => zero budget for any real output.
        $config->setMemoryLimitHeadroomPercent(100);
        $filterHelper = new FilterHelper($config);

        $compressed = gzcompress(str_repeat('A', 100000), 9);

        $this->expectException(MemoryLimitException::class);
        $this->withMemoryLimit($this->finiteMemoryLimitAboveUsage(), function () use ($filterHelper, $compressed) {
            $filterHelper->decodeFilter('FlateDecode', $compressed);
        });
    }

    /**
     * An explicit setDecodeMemoryLimit() that a stream exceeds must also abort
     * with a MemoryLimitException rather than silently returning a truncated,
     * partially-decoded result - even with the memory guard disabled.
     */
    public function testDecodeFilterFlateDecodeAbortsWhenDecodeMemoryLimitExceeded(): void
    {
        $config = new Config();
        // Guard disabled; only a fixed per-stream decode cap is set.
        $config->setDecodeMemoryLimit(1000);
        $filterHelper = new FilterHelper($config);

        $compressed = gzcompress(str_repeat('Hello world. ', 10000), 9); // ~130 KB out

        $this->expectException(MemoryLimitException::class);
        $filterHelper->decodeFilter('FlateDecode', $compressed);
    }

    /**
     * With ample headroom a normal stream still decodes correctly and is not
     * misreported as a memory problem.
     */
    public function testDecodeFilterFlateDecodeSucceedsWithAmpleHeadroom(): void
    {
        $config = new Config();
        $config->setMemoryLimitHeadroomPercent(1);
        $filterHelper = new FilterHelper($config);

        $compressed = gzcompress('Compress me', 9);

        $this->withMemoryLimit($this->finiteMemoryLimitAboveUsage(), function () use ($filterHelper, $compressed) {
            $this->assertEquals('Compress me', $filterHelper->decodeFilter('FlateDecode', $compressed));
        });
    }

    /**
     * A genuinely corrupt (but small) stream must still raise the regular
     * "invalid data" error even when the memory guard is enabled, i.e. it must
     * not be misclassified as a memory problem.
     */
    public function testDecodeFilterFlateDecodeCorruptStreamIsNotReportedAsMemoryWithGuardOn(): void
    {
        $config = new Config();
        $config->setMemoryLimitHeadroomPercent(1);
        $filterHelper = new FilterHelper($config);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('decodeFilterFlateDecode: invalid data');
        $this->withMemoryLimit($this->finiteMemoryLimitAboveUsage(), function () use ($filterHelper) {
            $filterHelper->decodeFilter('FlateDecode', 'this is not deflate data');
        });
    }

    /**
     * The pure-PHP RunLengthDecode decoder is interruptible: a stream that
     * expands past the available headroom must abort with a
     * MemoryLimitException from within its decoding loop.
     */
    public function testDecodeFilterRunLengthDecodeAbortsOnInsufficientHeadroom(): void
    {
        $config = new Config();
        $config->setMemoryLimitHeadroomPercent(100);
        $filterHelper = new FilterHelper($config);

        // Many "repeat the next byte 128 times" blocks => large expansion, and
        // enough loop iterations to cross the throttled memory check.
        $runLength = str_repeat(\chr(129).'A', 100000);

        $this->expectException(MemoryLimitException::class);
        $this->withMemoryLimit($this->finiteMemoryLimitAboveUsage(), function () use ($filterHelper, $runLength) {
            $filterHelper->decodeFilter('RunLengthDecode', $runLength);
        });
    }

    /*
     * Test for filters not being implemented yet.
     */

    /**
     * CCITTFaxDecode
     */
    public function testDecodeFilterCCITTFaxDecode(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Decode CCITTFaxDecode not implemented yet.');

        $this->fixture->decodeFilter('CCITTFaxDecode', '');
    }

    /**
     * Crypt
     */
    public function testDecodeFilterCrypt(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Decode Crypt not implemented yet.');

        $this->fixture->decodeFilter('Crypt', '');
    }

    /**
     * DCTDecode
     */
    public function testDecodeFilterDCTDecode(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Decode DCTDecode not implemented yet.');

        $this->fixture->decodeFilter('DCTDecode', '');
    }

    /**
     * JBIG2Decode
     */
    public function testDecodeFilterJBIG2Decode(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Decode JBIG2Decode not implemented yet.');

        $this->fixture->decodeFilter('JBIG2Decode', '');
    }

    /**
     * JPXDecode
     */
    public function testDecodeFilterJPXDecode(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Decode JPXDecode not implemented yet.');

        $this->fixture->decodeFilter('JPXDecode', '');
    }
}
