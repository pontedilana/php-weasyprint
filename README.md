# PhpWeasyPrint

PhpWeasyPrint is a PHP library allowing PDF generation from a URL or an HTML page.
It's a wrapper for [WeasyPrint](https://weasyprint.org/), a smart solution helping web developers to create PDF documents, available everywhere Python runs.

You will have to download and install WeasyPrint to use PhpWeasyPrint (version 60 or greater is required).

Upgrading from 2.x? See [UPGRADING.md](UPGRADING.md).

This library is massively inspired by [KnpLabs/snappy](https://github.com/KnpLabs/snappy) and aims to be a drop-in replacement: its `GeneratorInterface` mirrors Snappy's method contract (same method names and behaviour), though it lives in its own namespace and is strictly typed (`string`-only input, declared return types).
See "[Differences with Snappy](#differences-with-snappy)" section to see how the two differs

## Requirements

* PHP 8.3, 8.4, 8.5 or 8.6
* WeasyPrint 60 or greater

## Installation using [Composer](https://getcomposer.org/)

```bash
$ composer require pontedilana/php-weasyprint
```

## Usage

### Initialization

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Pontedilana\PhpWeasyPrint\Pdf;

$pdf = new Pdf('/usr/local/bin/weasyprint');

// or you can do it in two steps
$pdf = new Pdf();
$pdf->setBinary('/usr/local/bin/weasyprint');
```

### Display the pdf in the browser

```php
$pdf = new Pdf('/usr/local/bin/weasyprint');
header('Content-Type: application/pdf');
echo $pdf->getOutput('https://www.github.com');
```

### Download the pdf from the browser

```php
$pdf = new Pdf('/usr/local/bin/weasyprint');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="file.pdf"');
echo $pdf->getOutput('https://www.github.com');
```

### Generate local pdf file

```php
$pdf = new Pdf('/usr/local/bin/weasyprint');
$pdf->generateFromHtml('<h1>Bill</h1><p>You owe me money, dude.</p>', '/tmp/bill-123.pdf');
```

### Pass options to PhpWeasyPrint

```php
// Type weasyprint -h to see the list of options
$pdf = new Pdf('/usr/local/bin/weasyprint');
$pdf->setOption('encoding', 'utf8');
$pdf->setOption('media-type', 'screen');
$pdf->setOption('presentational-hints', true);
$pdf->setOption('optimize-images', true);
$pdf->setOption('stylesheet', ['/path/to/first-style.css', '/path/to/second-style.css']);
$pdf->setOption('attachment', ['/path/to/image.png', '/path/to/logo.jpg']);
```

Each option accepts only values of its type, and `null` turns any option off:

- boolean flags (for example `quiet` and `pdf-forms`): `true` or `false`;
- numeric options (`dpi`, `jpeg-quality`, `timeout`): an integer, or a string of digits;
- repeatable options (`stylesheet`, `attachment`, `attachment-relationship`,
  `xmp-metadata`, `optimize-size`): a string or a list of strings;
- every other option: a string or a number.

Other values throw an `InvalidArgumentException` as soon as the option is set,
including per-call options. Callers remain responsible for validating user input.

For options whose value is constrained to a fixed set, you can pass a backed enum
instead of a raw string (it is converted to its scalar value automatically):

```php
use Pontedilana\PhpWeasyPrint\Enum\MediaType;
use Pontedilana\PhpWeasyPrint\Enum\PdfVariant;
use Pontedilana\PhpWeasyPrint\Enum\PdfVersion;

$pdf->setOption('media-type', MediaType::Screen);
$pdf->setOption('pdf-variant', PdfVariant::PdfA3b);
$pdf->setOption('pdf-version', PdfVersion::Pdf17);
```

### WeasyPrint version and system information

```php
$pdf = new Pdf('/usr/local/bin/weasyprint');
echo $pdf->getVersion(); // "70.0", usable with version_compare()
echo $pdf->getInfo();    // output of `weasyprint --info`
```

### Untrusted input

The library runs WeasyPrint with an argument list, never through a shell, and checks
the type of every option value, so no value can add arguments to the command. What
WeasyPrint does with a value it accepts is up to WeasyPrint: many inputs name files
or URLs that it reads and embeds in the PDF.

**HTML.** WeasyPrint fetches every resource the HTML refers to: stylesheets, images,
fonts and attachments. With HTML written by your users, a tag such as
`<link rel="attachment" href="file:///etc/passwd">` embeds a local file in the
generated PDF, and `http` URLs can reach hosts on your internal network (SSRF).
The library does not filter the HTML. If it is not fully trusted, restrict the
protocols WeasyPrint may fetch (WeasyPrint 67 or later):

```php
// Blocks file:// and other local access; keep only what your documents need.
$pdf->setOption('allowed-protocols', 'http,https,data');
```

Files passed through `stylesheet` and `attachment` keep working, and so does the
HTML input itself. Allowing `http` and `https` still lets the HTML reach internal
hosts: drop them if your documents do not load remote resources, or run WeasyPrint
where it cannot reach internal services.

**Paths, URLs and options.** Never pass a user's value unchecked to:

- the input of `generate()` or `getOutput()`: a local path is read even with
  `allowed-protocols` set, and a URL is fetched like the HTML resources. Fetch the
  page yourself and use `generateFromHtml()`, or check the scheme and host first;
- the output path: it decides where the PDF is written;
- `stylesheet` and `attachment`: a value naming an existing local file is read and,
  for `attachment`, embedded in the PDF. An `http` or `https` value is fetched by
  WeasyPrint, from any host it can reach, and an attachment's response is embedded
  too: `allowed-protocols` and `no-http-redirects` apply, a plain path ignores them.
  Text that only looks like content is still treated as a path when such a file
  exists, so do not pass user text as inline content either;
- `xmp-metadata`: WeasyPrint reads the file or URL it names and embeds it in PDF/A,
  PDF/UA and PDF/X documents;
- `base-url`, `allowed-protocols` and `cache-folder`: they change which resources
  WeasyPrint loads and where it writes its cache.

Exception messages hold the command, its option values and WeasyPrint's output, and
so do the logs: show them to developers, not to users.

### Allowed URL schemes

`stylesheet` and `attachment` values are URLs, local files or inline content. A URL
with an allowed scheme, `http` or `https` by default, is passed to WeasyPrint, which
fetches it under the same rules as the HTML (`allowed-protocols`, `no-http-redirects`,
`timeout`). A value with any other scheme is treated as inline content and saved to a
temporary file; this includes `file://` URLs unless you allow the `file` scheme.
Local files keep working through their plain filesystem path.

If you need other schemes, pass an allow-list as the fourth constructor argument:

```php
// Default: only http(s) URLs are passed to WeasyPrint
$pdf = new Pdf('/usr/local/bin/weasyprint');
$pdf->setOption('attachment', ['https://example.com/logo.png', '/path/to/local.png']);

// Opt in to additional schemes (e.g. ftp)
$pdf = new Pdf('/usr/local/bin/weasyprint', [], null, ['http', 'https', 'ftp']);

// Or, with named arguments (PHP 8.0+)
$pdf = new Pdf('/usr/local/bin/weasyprint', allowedSchemes: ['http', 'https', 'ftp']);
```

### Command execution

The WeasyPrint process is executed from an argument array (`new Process([...])`), **never through a shell**. This makes command injection through option values, filenames or the binary path structurally impossible: there is no shell to interpret metacharacters, so no escaping is involved at execution time.

`getCommand()` and `buildCommand()` still return the command as a human-readable, shell-escaped string, but that representation is used only for logging and exception messages — it is not what gets executed.

> **Note for libraries extending `AbstractGenerator`/`Pdf`:**
> if you override `executeCommand()`, its signature changed from `executeCommand(string $command)` to `executeCommand(array $command)`. The binary executability check also moved from `getEscapedBinary()` to the new `checkBinary()` method.

### Reset options
Options can be reset to their initial values with `resetOptions()` method.

```php
$pdf = new Pdf('/usr/local/bin/weasyprint');
// Set some options
$pdf->setOption('media-type', 'screen');
// ..
// Reset options
$pdf->resetOptions();
```

For `Pdf`, this restores the default 10-second WeasyPrint `timeout` option; the process
timeout set with `setTimeout()` is not an option and is left unchanged.

### Temporary files

Temporary HTML, generated output and inline option files are cleaned
up when each generation call finishes, including on failure. Files supplied by
the caller and the requested destination of `generate()` or `generateFromHtml()`
remain available.

Use `setTemporaryFolder('/path/to/temp')` to choose the temporary directory.
`getTemporaryFiles()` returns a snapshot of the remaining registered paths, and
`removeTemporaryFiles()` retries cleanup if a file could not be deleted earlier.
Destruction and shutdown also attempt cleanup.

### Timeouts

PhpWeasyPrint has two independent timeouts, both 10 seconds by default:

| | Process timeout | WeasyPrint `timeout` option |
|---|---|---|
| Limits | the whole generation, from start to finish | each HTTP request WeasyPrint makes (stylesheets, images, fonts...) and each attachment download |
| When it expires | the process is stopped and no PDF is produced | that resource is skipped, or rendering fails with `fail-on-http-errors` |
| Set with | `setTimeout()`, `disableTimeout()` | the `timeout` option |

```php
$pdf = new Pdf('/usr/local/bin/weasyprint');
$pdf->setTimeout(60);              // the whole generation may take up to 60 seconds
$pdf->setOption('timeout', 5);     // each HTTP request may take up to 5 seconds

$pdf->getOutput('https://example.com/report', ['timeout' => 20]); // this call only
```

The order of the calls does not matter: each one changes only its own timeout.

The process timeout is the one that protects you from hanging or runaway processes,
so keep it longer than the request timeout: a document loading several slow
resources can hit the process timeout while each request is still within its own.

Disable them separately:

```php
$pdf->disableTimeout();            // or setTimeout(null): no limit on the process
$pdf->setOption('timeout', null);  // no limit on WeasyPrint's requests
```

Disable the process timeout if you run inside a *queue worker*, *job runner* or other
environment that already enforces one (e.g. Symfony Messenger, Laravel Queue,
Supervisor), to avoid conflicting limits.

`resetOptions()` restores the `timeout` option to 10 seconds and leaves the process
timeout as it is.

## Differences with Snappy

Although PhpWeasyPrint and Snappy are interchangeable, there are a couple of differences between the two, due to WeasyPrint CLI API:

* WeasyPrint doesn't support multiple sources to be merged in one single output pdf, so only one input source (string or URL) is accepted in PhpWeasyPrint;
* WeasyPrint version >= 53 doesn't generate images, so image generation from HTML string or URL is possible only with WeasyPrint lower versions and an unsupported PhpWeasyPrint version (`Pontedilana\PhpWeasyPrint\Image` has been successfully tested with Weasyprint 52.5 on PhpWeasyPrint 0.13.0).

## Running tests

The test suites use PHPUnit 12.5 and require PHP 8.3 or newer.
Run `composer unit-tests` for the unit suite, which does not require network access
or an installed WeasyPrint binary. Run `composer check-cs` and
`composer static-analysis` for coding standards and static analysis.

The integration suite requires a real WeasyPrint installation:

```bash
WEASYPRINT_BINARY=/usr/local/bin/weasyprint composer integration-tests
```

CI runs this suite with WeasyPrint 60.0, 69.0 and 70.0. The WeasyPrint 60.0
installation pins `pydyf` to 0.8.0 for compatibility with its older PDF API.

## Bugs & Support

If you found a bug please fill a [detailed issue](https://github.com/pontedilana/php-weasyprint/issues) with all the following points.
If you need some help, please at least provide a complete reproducer, so we could help you based on facts rather than assumptions.

* OS and its version
* WeasyPrint, its version and how you installed it
* A complete reproducer with relevant PHP and html/css/js code

If your reproducer is big, please try to shrink it. It will help everyone to narrow the bug.

## Credits

PhpWeasyPrint has been originally developed by the [Pontedilana](https://www.pontedilana.it) dev team.  
Snappy has been originally developed by the [KnpLabs](https://knplabs.com) team.
