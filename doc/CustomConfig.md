# Configuring the behavior of the parser

To change the behavior of the parser, create a `Config` object and pass it to the parser.
In this case, we're setting the font space limit.
Changing this value can be helpful when `getText()` returns a text with too many spaces.

```php
$config = new \Smalot\PdfParser\Config();
$config->setFontSpaceLimit(-60);
$parser = new \Smalot\PdfParser\Parser([], $config);
$pdf = $parser->parseFile('document.pdf');
// output extracted text
// echo $pdf->getText();
```

## Config options overview

The `Config` class has the following options:

| Option                   | Type    | Default         | Description                                                                                                                                          |
|--------------------------|---------|-----------------|------------------------------------------------------------------------------------------------------------------------------------------------------|
| `setDecodeMemoryLimit`   | Integer | `0`             | Maximum output size, in bytes, of a single stream decompression. A stream that exceeds it aborts with a `MemoryLimitException`. `0` means unlimited.   |
| `setMemoryLimitHeadroomPercent` | Integer | `0`      | Minimum free headroom (0-100%) of the PHP `memory_limit` the memory guard keeps before throwing a `MemoryLimitException`. `0` disables the guard (opt-in). |
| `setFontSpaceLimit`      | Integer | `-50`           | Changing font space limit can be helpful when `Parser::getText()` returns a text with too many spaces.                                               |
| `setIgnoreEncryption`    | Boolean | `false`         | Read PDFs that are not encrypted but have the encryption flag set. This is a temporary workaround, don't rely on it.                                 |
| `setHorizontalOffset`    | String  | ` `             | When words are broken up or when the structure of a table is not preserved, you may get better results when adapting `setHorizontalOffset`.          |
| `setPdfWhitespaces`      | String  | `\0\t\n\f\r `   |                                                                                                                                                      |
| `setPdfWhitespacesRegex` | String  | `[\0\t\n\f\r ]` |                                                                                                                                                      |
| `setRetainImageContent`  | Boolean | `true`          | If parsing fails due to memory exhaustion, you can set the value to `false`. This will reduce memory usage, although it will no longer retain image content. |
| `setContentSpooling`     | Boolean | `false`         | If parsing large documents fails due to memory exhaustion, set this to `true` to spool decoded stream content to a temporary file instead of keeping it in memory. Lowers peak memory usage at the cost of some extra disk I/O. |


## option setDecodeMemoryLimit + setRetainImageContent (manage memory usage)

If parsing fails because of memory exhaustion, you can use the following options.

```php
$config = new \Smalot\PdfParser\Config();
// Whether to retain raw image data as content or discard it to save memory
$config->setRetainImageContent(false);
// Maximum output size, in bytes, of a single stream decompression
$config->setDecodeMemoryLimit(1000000);
$parser = new \Smalot\PdfParser\Parser([], $config);
```

A stream whose decompressed size exceeds `setDecodeMemoryLimit()` aborts with a
`\Smalot\PdfParser\Exception\MemoryLimitException` rather than silently returning a
truncated, partially-decoded result, so wrap parsing in a `try`/`catch` if you set it.
For a dynamic limit that follows the actual memory available, use
`setMemoryLimitHeadroomPercent()` (see below) instead of, or in addition to, a fixed cap.

## option setMemoryLimitHeadroomPercent (abort before running out of memory)

Some documents are simply too large to be parsed within the available memory. By
default such a document aborts with an *uncatchable* PHP out-of-memory fatal error,
which you cannot recover from. To turn this into a recoverable situation, enable the
memory guard. While parsing, it periodically compares the current memory usage against
the PHP `memory_limit` and throws a catchable
`\Smalot\PdfParser\Exception\MemoryLimitException` once less than the configured headroom
remains.

The guard is **opt-in**: it does nothing until you set a headroom percentage greater
than `0`.

```php
$config = new \Smalot\PdfParser\Config();
// Abort once memory usage reaches 90% of the PHP memory_limit (i.e. keep 10% free).
$config->setMemoryLimitHeadroomPercent(10);

$parser = new \Smalot\PdfParser\Parser([], $config);

try {
    $pdf = $parser->parseFile('huge-document.pdf');
} catch (\Smalot\PdfParser\Exception\MemoryLimitException $e) {
    // handle the oversized document gracefully instead of crashing
}
```

Notes:

- The guard works off the PHP `memory_limit`, so it is a no-op when that is `-1`
  (unlimited). On CLI, where `memory_limit` is often `-1`, set a finite `memory_limit`
  (via `php.ini` or `ini_set()`) for the guard to have a ceiling to work from.
- The guard checks at the heavy steps of parsing *and* while decoding streams: it bounds
  each `FlateDecode` decompression to the remaining headroom (so one oversized compressed
  stream fails with a `MemoryLimitException` instead of exhausting memory), and it
  periodically checks during the pure-PHP `LZWDecode`, `RunLengthDecode` and
  `ASCII85Decode` decoders so a decompression bomb is interrupted mid-decode.
- You do **not** need to set `setDecodeMemoryLimit()` for this: while the guard is
  enabled, every stream decode is automatically capped to the remaining headroom, as if
  `setDecodeMemoryLimit()` were set for you on each decode. The two settings differ in
  scope: `setMemoryLimitHeadroomPercent()` governs total process memory, while
  `setDecodeMemoryLimit()` is a fixed per-stream output cap. If you set `setDecodeMemoryLimit()`
  explicitly, it still applies and takes precedence whenever it is tighter than the headroom.
- For maximum safety on image-heavy documents, combine it with
  `setRetainImageContent(false)`.

## option setContentSpooling (manage memory usage)

When parsing large documents, the bulk of the memory a parsed document keeps
alive is the decoded content of its stream objects. Enabling content spooling
writes that content to a single temporary file as objects are parsed and reads
it back on demand, so the full set of decoded streams no longer has to reside in
memory at once. This noticeably lowers peak memory usage for large files in
exchange for a small amount of disk I/O. The extracted text and document details
are identical with the option on or off.

```php
$config = new \Smalot\PdfParser\Config();
// Spool decoded stream content to a temporary file instead of memory
$config->setContentSpooling(true);
$parser = new \Smalot\PdfParser\Parser([], $config);
```

The temporary file is created in the system temp directory and removed
automatically once the parsed document is no longer referenced.

## option setHorizontalOffset

When words are broken up or when the structure of a table is not preserved, you can use `setHorizontalOffset`.

```php
$config = new \Smalot\PdfParser\Config();
// An empty string can prevent words from breaking up
$config->setHorizontalOffset('');
// A tab can help preserve the structure of your document
$config->setHorizontalOffset("\t");
$parser = new \Smalot\PdfParser\Parser([], $config);
```

## option setFontSpaceLimit

Changing font space limit can be helpful when `getText()` returns a text with too many spaces.

```php
$config = new \Smalot\PdfParser\Config();
$config->setFontSpaceLimit(-60);
$parser = new \Smalot\PdfParser\Parser([], $config);
$pdf = $parser->parseFile('document.pdf');
```

## option setIgnoreEncryption

In some cases PDF files may be internally marked as encrypted even though the content is not encrypted and can be read.
This can be caused by the PDF being created by a tool that does not properly set the encryption flag.
If you are sure that the PDF is not encrypted, you can ignore the encryption flag by setting the `ignoreEncryption` flag to `true` in a custom `Config` instance.

```php
$config = new \Smalot\PdfParser\Config();
$config->setIgnoreEncryption(true);

$parser = new \Smalot\PdfParser\Parser([], $config);
$pdf = $parser->parseFile('document.pdf');
```
