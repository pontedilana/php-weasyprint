# Upgrading

This document describes the backward-incompatible changes between major versions
and how to adapt your code.

## From 2.x to 3.0

### Requirements

- **PHP 8.3+** is now required. Support for PHP 7.4, 8.0, 8.1 and 8.2 has been dropped.
- **`symfony/process` 6.4, 7.4 or 8.0** is required. Support for Symfony 5.4 (end of life) has been dropped.

If you run on an older PHP or Symfony version, stay on the `2.x` branch until you can upgrade.

Upgrading to the latest 2.10 release first helps: it marks most of the API removed in
3.0 as deprecated, and the removed options and the option values 3.0 rejects trigger
a silenced `E_USER_DEPRECATED` you can log.

### Option value validation

Each option now accepts only values of its type. Values are checked in the
constructor, `setOption()`, `setOptions()` and per-call options, before WeasyPrint is
executed, and any other value throws `InvalidArgumentException`:

| Options | Accepted values |
|---|---|
| Flags (`quiet`, `pdf-forms`, `presentational-hints`, ...) | `true`, `false` |
| `dpi`, `jpeg-quality`, `timeout` | an integer, or a string of digits |
| `stylesheet`, `attachment`, `attachment-relationship`, `xmp-metadata`, `optimize-size` | a string or a list of strings |
| every other option | a string or a number |

`null` turns any option off. `false` only works for flags, and an empty array only
for the repeatable options in the table, which now default to an empty array
instead of `null`:

```php
// Before (2.x)
$pdf->getOutput($url, ['timeout' => false, 'media-type' => false]);

// After (3.0)
$pdf->getOutput($url, ['timeout' => null, 'media-type' => null]);
```

Numbers are no longer truncated: `dpi => '300.0'` or `timeout => 0.5` now throw
instead of becoming `300` and `0`.

`pdf-variant` is also validated against the values returned by
`WeasyPrintOptionValues::getAllowedValues('pdf-variant')`. Use a supported value or a
`PdfVariant` enum case. If your application previously handled these failures only
as process errors, update it to handle `InvalidArgumentException` during option
configuration as well. Free-form options such as `media-type` and `pdf-version` are
not restricted to enum cases.

### Process and WeasyPrint timeouts are separate

In 2.x, `setTimeout()` set both the process timeout and WeasyPrint's `timeout` option.
In 3.0 each has its own setting, and the order of the calls no longer matters:

| | 2.x | 3.0 |
|---|---|---|
| `setTimeout(30)` | process 30 s, WeasyPrint 30 s | process 30 s, WeasyPrint unchanged |
| `disableTimeout()` | no process limit, no WeasyPrint limit | no process limit, WeasyPrint unchanged |
| `setOption('timeout', 30)` | WeasyPrint 30 s, until the next `setTimeout()` | WeasyPrint 30 s |
| `resetOptions()` | WeasyPrint timeout removed | WeasyPrint back to 10 s, process unchanged |

Both still default to 10 seconds. If you called `setTimeout()` or `disableTimeout()`
and want the old behaviour, set the option as well:

```php
// Before (2.x)
$pdf->setTimeout(30);

// After (3.0)
$pdf->setTimeout(30);           // the whole process
$pdf->setOption('timeout', 30); // each HTTP request

// Before (2.x)
$pdf->disableTimeout();

// After (3.0)
$pdf->disableTimeout();
$pdf->setOption('timeout', null);
```

A per-call `timeout` option still changes only WeasyPrint's timeout for that call.
To give one call more time to run, change the process timeout around it with
`setTimeout()`.

### Backed enums for option values (optional)

`Enum\PdfVariant`, `Enum\MediaType` and `Enum\PdfVersion` are now available and accepted by `setOption()`,
`setOptions()` and per-call options. This is **additive** — plain strings keep working —
but it is the recommended way to set those options:

```php
use Pontedilana\PhpWeasyPrint\Enum\PdfVariant;

$pdf->setOption('pdf-variant', PdfVariant::PdfA3b); // instead of 'pdf/a-3b'
```

### Removed WeasyPrint options

The deprecated options `format` and `resolution` have been removed: they
are no longer part of the WeasyPrint 60+ CLI (PNG output and these options were dropped
upstream). Passing any of them to `setOption()` / `setOptions()` or as a per-call option now
throws an `InvalidArgumentException`.

- `format` / `resolution`: WeasyPrint only produces PDF since version 53; there is no
  replacement. Remove them from your option arrays.

The `info` and `version` options have been removed as well, with the same
`InvalidArgumentException`. With these flags WeasyPrint prints the requested
information and exits without writing a PDF, so a generation using them always
failed. Use the new methods to read that information:

```php
$pdf->getVersion(); // "70.0", usable with version_compare()
$pdf->getInfo();    // system, WeasyPrint, Python and library versions
```

`optimize-size` remains accepted for compatibility with WeasyPrint 60. It was
deprecated in WeasyPrint 59 and removed in WeasyPrint 61. For newer versions,
use `optimize-images` for image optimization.

### Removed unused API

- `Exception\UnsupportedWeasyPrintVersionException` has been removed. The library
  never threw it; remove it from your `catch` blocks.
- The protected `Pdf::$optionsWithContentCheck` property has been removed. Inline
  `stylesheet` content is saved to a `.css` temporary file and inline `attachment`
  content to a `.temp` one; subclasses can no longer change these extensions.

### Shell-free command execution

The WeasyPrint binary is now executed from an argument array (`new Process([...])`)
instead of a shell command string (`Process::fromShellCommandline()`). Execution no
longer goes through a shell, which removes shell-command injection as a class of
vulnerability.

**If you only use the public API** (`generate()`, `generateFromHtml()`, `getOutput()`,
`getOutputFromHtml()`), the method signatures in `GeneratorInterface` are unchanged.
Option validation, removed options and error handling still change as described in
this guide.

**If you extend `AbstractGenerator` or `Pdf`**, the execution hooks changed as follows:

#### `executeCommand()` now receives an array

The signature changed from a shell string to an argument list:

```php
// Before (2.x)
protected function executeCommand(string $command): array
{
    // ...
}

// After (3.0)
protected function executeCommand(array $command): array
{
    // $command is now a list<string>, e.g. ['/usr/bin/weasyprint', '--encoding=utf-8', '--', 'in.html', 'out.pdf']
    // ...
}
```

If you override it to add behavior around execution, delegate to the parent to
preserve the configured environment and timeout:

```php
protected function executeCommand(array $command): array
{
    // Add custom behavior here.
    return parent::executeCommand($command);
}
```

If you execute the process yourself, pass the argument array to `new Process()`
and supply your own environment and timeout. The parent's `$env` and `$timeout`
properties are private.

#### Command customization moves to `buildCommandArray()`

Overrides of `getCommand()` or `buildCommand()` no longer alter the arguments passed
to WeasyPrint. `generate()` no longer calls `getCommand()`; it calls
`buildCommandArray()` for execution and `buildCommand()` for the log representation.

Move any execution customization to the new protected method:

```php
protected function buildCommandArray(string $binary, string $input, string $output, array $options = []): array
{
    // Apply custom options or adjust the input/output paths here.
    return parent::buildCommandArray($binary, $input, $output, $options);
}
```

Do not shell-escape the array elements. If you change the execution arguments,
keep any custom log representation consistent with them.

#### Binary check moved to `checkBinary()`

The executability check was extracted out of `getEscapedBinary()` into a new
`checkBinary()` method, which is called by both the array (execution) and string
(logging) code paths.

If you overrode `getEscapedBinary()` only to skip the executable check (e.g. a test
double using a stub binary), override `checkBinary()` instead:

```php
// Before (2.x)
protected function getEscapedBinary(string $binary): string
{
    return \escapeshellarg($binary); // skip is_executable() check
}

// After (3.0)
protected function checkBinary(string $binary): void
{
    // skip the is_executable() check
}
```

### Command arguments

Each option value is now passed in the same argument as its option
(`--media-type=print` instead of `--media-type`, `print`), and the input and output
paths always follow a `--` separator. WeasyPrint can therefore never read a value or
a path as another option. Code that reads the command array, or the string returned
by `getCommand()`, must expect this form.

### Command string representation

`getCommand()` and `buildCommand()` still return the command as a shell-escaped
string, but that string is now used **only** for logging and exception messages — it is
no longer what gets executed. Existing display and logging calls remain available;
execution customizations must use `buildCommandArray()` as described above.

### Replacing existing output files

With `overwrite=true`, an existing output file remains in place until generation
succeeds. The process writes to a temporary file in the destination directory;
only a successful process with a non-empty output replaces the original file.
A failed generation removes the temporary output and preserves the original.

The protected `prepareOutput()` method now validates the destination without
deleting it. Subclasses overriding this method must also preserve existing files.
During replacement, command hooks and logs refer to the temporary output path;
`generate()` still publishes the result at the requested destination.

### Temporary file ownership and lifetime

The public `$temporaryFiles` property is now private. Replace read access with
`$pdf->getTemporaryFiles()`, which returns a snapshot of the registered paths.
Changing that array does not register files for deletion. The generator only
cleans up temporary files it created; caller-supplied input, output, stylesheet
and attachment files are not registered for cleanup.

Temporary HTML, output and option files are now removed before a generation call
returns or throws. Subclasses inspecting these files after calling a parent
generation method must move that work inside the generation hooks, while the files
still exist. Files created before the call are preserved for the enclosing call
or explicit cleanup.

`removeTemporaryFiles()` remains available and can be called repeatedly. It tracks
files across changes to `setTemporaryFolder()` and retains failed deletions for a
later cleanup attempt. Destruction and shutdown still provide fallback cleanup,
without keeping otherwise unused generator instances alive until shutdown.

The protected `createTemporaryFile(null, ...)` method now creates and reserves an
empty file. Subclasses using it for an output path must pass `overwrite: true` to
`generate()`, as `getOutput()` now does internally. Temporary names are random and
created exclusively; creation failures and incomplete writes throw
`RuntimeException`. Extensions containing path separators or null bytes throw
`InvalidArgumentException`.

### Error handling corrections

Every non-zero process exit code now throws `RuntimeException`, even when stderr is
empty. Previously, a failed process could be treated as successful if it left a
non-empty output file. Callers must handle the exception instead of consuming a
partial result.

`file://` values of `stylesheet` and `attachment` are now treated as inline content,
like any other scheme missing from the allowed schemes. Pass the plain path
instead (`/path/to/style.css`), or add `file` to the allowed schemes.

`attachment` URLs are no longer downloaded by the library: they are passed to
WeasyPrint, which fetches them like `stylesheet` URLs and the resources of the
HTML. WeasyPrint's `allowed-protocols`, `no-http-redirects`, `fail-on-http-errors`
and `timeout` options apply to them. A URL that cannot be read no longer throws an
exception from the library: set `fail-on-http-errors` to make the generation fail,
otherwise WeasyPrint skips the attachment.

### Development tooling

The repository's unit and integration suites now use PHPUnit 12.5, with PHP
attributes for metadata and static data providers. This only affects contributors
and projects reusing these tests: Composer does not install this library's
`require-dev` dependencies in consuming applications.

Run `composer unit-tests` for unit tests and set `WEASYPRINT_BINARY` when running
`composer integration-tests`. Both suites fail on warnings, deprecations and notices.
