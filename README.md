# PhpWeasyPrint

PhpWeasyPrint is a PHP library allowing PDF generation from a URL or an HTML page.
It's a wrapper for [WeasyPrint](https://weasyprint.org/), a smart solution helping web developers to create PDF documents, available everywhere Python runs.

You will have to download and install WeasyPrint to use PhpWeasyPrint (version 60 or greater is required).

This library is massively inspired by [KnpLabs/snappy](https://github.com/KnpLabs/snappy) and aims to be a drop-in replacement: its `GeneratorInterface` mirrors Snappy's method contract (same method names and behaviour), though it lives in its own namespace and is strictly typed (`string`-only input, declared return types).
See "[Differences with Snappy](#differences-with-snappy)" section to see how the two differs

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

Boolean flags (for example, `quiet` and `pdf-forms`) accept only `true`, `false`, or
`null`. Other values throw an `InvalidArgumentException` when building the command,
including during PDF generation. Callers remain responsible for validating user input.

3.0 checks every option against its type: `dpi`, `jpeg-quality` and `timeout` take an
integer, `stylesheet`, `attachment`, `attachment-relationship`, `xmp-metadata` and
`optimize-size` a string or a list of strings, and the other options a string or a
number. `null` turns any option off, `false` only a flag and an empty array only a
repeatable option. Since 2.10, a value 3.0 will reject, such as
`false` to turn off `timeout` or `'300.0'` for `dpi`, triggers a silenced
`E_USER_DEPRECATED` you can log to find it.

### Untrusted input

WeasyPrint reads every file and URL it is given and embeds what it reads in the PDF.
Never pass a user's value unchecked to:

- the HTML, or the input of `generate()` and `getOutput()`: WeasyPrint fetches every
  resource the HTML refers to, including `file://` URLs and hosts on your internal
  network. With WeasyPrint 67 or later, restrict them with
  `$pdf->setOption('allowed-protocols', 'http,https,data')`;
- the output path: it decides where the PDF is written;
- `stylesheet` and `attachment`: a value naming an existing local file is read and,
  for `attachment`, embedded in the PDF; an `http` or `https` value is fetched by
  WeasyPrint from any host it can reach;
- `xmp-metadata`, `base-url`, `allowed-protocols` and `cache-folder`: they name files
  WeasyPrint reads or writes, or change which resources it loads.

Exception messages and logs hold the command and its option values: show them to
developers, not to users.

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

### WeasyPrint version and system information

```php
$pdf = new Pdf('/usr/local/bin/weasyprint');
echo $pdf->getVersion(); // "70.0", usable with version_compare()
echo $pdf->getInfo();    // output of `weasyprint --info`
```

The `info` and `version` options are deprecated since 2.9 and removed in 3.0: they make WeasyPrint exit without writing a PDF.

### Timeouts

A default timeout of 10 seconds is set for the WeasyPrint process to prevent orphaned or hanging processes.  
This is a defensive measure that applies in most cases and helps ensure system stability.

You can change the timeout with the `setTimeout()` method:

```php
$pdf = new Pdf('/usr/local/bin/weasyprint');
$pdf->setTimeout(30); // 30 seconds
```

The timeout can be disabled entirely using either of the following:

```php
$pdf->setTimeout(null);
// or
$pdf->disableTimeout();
```

This is especially useful if you're running inside a *queue worker*, *job runner*, or other environments that already handle timeouts (e.g. Symfony Messenger, Laravel Queue, Supervisor).  
Disabling the internal timeout in those cases avoids conflicts with higher-level timeout strategies.

> **Note:**  
> The `setTimeout()` method affects **both**:
> - how long the process is allowed to run before being forcibly stopped, and
> - the `--timeout` option passed to the WeasyPrint command-line tool.
>
> If you only want to disable WeasyPrint's own timeout (while keeping the execution time limit), use:
>
> ```php
> $pdf->setOption('timeout', null);
> ```

> **Changing in 3.0:**
> `setTimeout()` and `disableTimeout()` will set only the process timeout, and the
> `timeout` option only WeasyPrint's timeout for each HTTP request. To keep both
> limits after upgrading, set the option too:
>
> ```php
> $pdf->setTimeout(30);
> $pdf->setOption('timeout', 30);
> ```

## Differences with Snappy

Although PhpWeasyPrint and Snappy are interchangeable, there are a couple of differences between the two, due to WeasyPrint CLI API:

* WeasyPrint doesn't support multiple sources to be merged in one single output pdf, so only one input source (string or URL) is accepted in PhpWeasyPrint;
* WeasyPrint version >= 53 doesn't generate images, so image generation from HTML string or URL is possible only with WeasyPrint lower versions and an unsupported PhpWeasyPrint version (`Pontedilana\PhpWeasyPrint\Image` has been successfully tested with Weasyprint 52.5 on PhpWeasyPrint 0.13.0).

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

