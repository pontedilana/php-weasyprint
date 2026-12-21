# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog(https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning(https://semver.org/spec/v2.0.0.html).

## Unreleased
### Added
- Backed enums `Enum\PdfVariant`, `Enum\MediaType` and `Enum\PdfVersion` for the most common option values; `setOption()`/`setOptions()` and per-call options now accept a `BackedEnum` and convert it to its scalar value. `WeasyPrintOptionValues` derives its allow-list from `PdfVariant` (`PdfVersion` is a convenience only — WeasyPrint does not constrain `pdf-version`)
- New `buildCommandArray()` and `checkBinary()` protected methods on `AbstractGenerator`
- New `AbstractGenerator::getTimeout()` method returning the process timeout
- New `Pdf::getVersion()` method returning the WeasyPrint version number (e.g. `70.0`, usable with `version_compare()`) and `Pdf::getInfo()` method returning the output of `weasyprint --info`

### Removed
- **[BC break]** Drop support for PHP 7.4, 8.0, 8.1 and 8.2; the minimum required version is now PHP 8.3
- **[BC break]** Drop support for Symfony 5.4 (end of life); supported `symfony/process` versions are now 6.4, 7.4 and 8.0
- **[BC break]** Remove the deprecated WeasyPrint options `format` and `resolution`, which are no longer supported by WeasyPrint 60+ (PNG output and these options were removed upstream). Setting them now throws an `InvalidArgumentException`
- **[BC break]** Remove the `info` and `version` options: WeasyPrint prints the requested information and exits without writing a PDF, so every generation using them failed. Setting them now throws an `InvalidArgumentException`; use the new `Pdf::getInfo()` and `Pdf::getVersion()` methods instead
- **[BC break]** Remove `Exception\UnsupportedWeasyPrintVersionException`, which the library never threw
- **[BC break]** Remove the protected `Pdf::$optionsWithContentCheck` property; inline `stylesheet` content is always saved with the `.css` extension

### Changed
- **[BC break]** Make `temporaryFiles` private; use `getTemporaryFiles()` to inspect a snapshot of the generator's temporary file paths.
- **[BC break]** Remove temporary HTML, output and option files when each generation call finishes, including on failure. The protected `createTemporaryFile(null, ...)` method now reserves an empty file instead of returning an unused path.
- **[BC break]** Validate `pdf-variant` values against `WeasyPrintOptionValues`; unsupported values now throw `InvalidArgumentException` when supplied to the constructor, `setOption()`, `setOptions()` or per-call options, before WeasyPrint is executed.
- **[BC break]** The WeasyPrint process is now executed from an argument array (`new Process([...])`) instead of a shell command string (`Process::fromShellCommandline()`). Execution no longer goes through a shell, removing shell-command injection as a class of vulnerability. The escaped string form (`getCommand()` / `buildCommand()`) is retained for logging and exception messages only.
- **[BC break]** Overrides of `getCommand()` or `buildCommand()` no longer customize the executed command; subclasses must override `buildCommandArray()` to change execution arguments. `generate()` no longer calls `getCommand()`.
- **[BC break]** `executeCommand()` signature changed from `executeCommand(string $command)` to `executeCommand(array $command)`. Subclasses overriding it must be updated.
- **[BC break]** Validate option values against the option type when they are set: boolean flags accept only `true` or `false`, numeric options an integer or a string of digits (decimals are no longer truncated), repeatable options (`stylesheet`, `attachment`, `attachment-relationship`, `xmp-metadata`, `optimize-size`) a string or a list of strings, and every other option a string or a number. `null` turns any option off; `false` no longer turns off options that take a value, and an empty array turns off only repeatable options, which now all default to an empty array. Other values throw an `InvalidArgumentException`.
- **[BC break]** Pass each option value to WeasyPrint in the same argument as its option (`--media-type=print`), and put the input and output paths after a `--` separator, so a value or path starting with `-` can no longer be read as another option. `getCommand()` shows the same form, and overrides of `buildCommandArray()` or `executeCommand()` receive one argument per value.
- **[BC break]** Separate the two timeouts: `setTimeout()` and `disableTimeout()` now set only the process timeout, as in Snappy, and the `timeout` option sets only WeasyPrint's timeout for each HTTP request. The `timeout` option still defaults to 10 seconds, and `resetOptions()` restores that default without changing the process timeout.
- **[BC break]** Pass `attachment` URLs to WeasyPrint instead of downloading them in PHP, like `stylesheet` URLs. WeasyPrint's `allowed-protocols`, `no-http-redirects`, `fail-on-http-errors` and `timeout` options now apply to them, and PHP no longer reads an unbounded response into memory. An unreadable URL no longer throws `CouldNotReadFileContentException`: WeasyPrint reports it, and fails only with `fail-on-http-errors` (GHSA-cx6c-r9xv-pxr8, also fixed in 2.10.1).
- **[BC break]** Treat `file://` values of `stylesheet` and `attachment` like any other scheme missing from the allow-list: they are saved as inline content instead of being passed to WeasyPrint, which read the local file. Use the plain path, or add `file` to the allowed schemes (GHSA-cx6c-r9xv-pxr8, also fixed in 2.10.1).
- **[BC break]** The binary executability check moved out of `getEscapedBinary()` into the new `checkBinary()` method. Subclasses overriding `getEscapedBinary()` to bypass the check (e.g. test doubles) must override `checkBinary()` instead.
- The logged command string (`getCommand()` / `buildCommand()`) now quotes the numeric values of `dpi`, `jpeg-quality` and `timeout` like every other value (`--dpi='300'`).
- Upgrade development tooling to PHPUnit 12.5; this does not add a PHPUnit dependency to applications installing the library.

### Fixed
- Release generator instances and their temporary files in long-running workers; cleanup tracks each file's original directory even after `setTemporaryFolder()` changes, and retries failed deletions.
- Reserve temporary files exclusively with random names and reject incomplete content writes.
- Preserve existing output files when overwriting fails; generate to a sibling temporary file and replace the destination only after process and output checks succeed.
- Preserve per-call `null` option overrides, and empty lists for repeatable options, without restoring instance defaults or creating empty attachments and stylesheets.
- Reject every non-zero process exit code with `RuntimeException`, including failures with empty stderr; a non-empty partial output file is no longer returned as a successful result.
- Accept an output directory created by a concurrent process between the existence check and `mkdir()`, instead of failing with "could not be created".
- Stop probing `stylesheet` and `attachment` values that use a stream wrapper (`ftp://`, `phar://`, ...) with `is_file()`, which connected to the remote host before the scheme allow-list applied. Such values are now always treated as inline content unless their scheme is allowed; `file://` URLs and plain paths keep working.
- Stop probing `stylesheet` and `attachment` values that are UNC paths (`\\host\share\file`, `//host/share/file`) with `is_file()`, which on Windows connected to the host over SMB and could expose the server's NTLM credentials. Such values are now treated as inline content (GHSA-cx6c-r9xv-pxr8, also fixed in 2.10.1).
- Reject an output path that is a dangling symbolic link; WeasyPrint wrote through it, creating the file the link pointed to, for example where another local user had planted the link in a shared folder (GHSA-cx6c-r9xv-pxr8, also fixed in 2.10.1).
- Keep the permissions of an existing output file when it is overwritten; the replacement was created with the default permissions, which could make a restricted file world-readable.
- Create temporary HTML, output and option files with `0600` permissions, so other local users cannot read them in a shared temporary folder. A WeasyPrint binary that runs as a different user (e.g. a `sudo` or container wrapper) can no longer read them.
- Log only the names of the configured environment variables, not their values, which may hold credentials.
- Accept relative output filenames containing a colon, such as `2026-11-23T10:00.pdf` or `report:v2.pdf`; they were read as an unsupported scheme. Only `scheme://` and `data:`, the prefixes that select a PHP stream wrapper, count as a scheme now.
- Pass `file://` output destinations to WeasyPrint as plain paths; WeasyPrint read the scheme as part of the filename and failed. A `file://` URL must hold an absolute path (`file:///path/to/file.pdf`); other forms throw an `InvalidArgumentException`.
- Reject non-boolean values for boolean options (`quiet`, `pdf-forms`, ...) as soon as they are set, so a string value can no longer add WeasyPrint arguments such as `--attachment` (GHSA-c8gw-73m2-px9r, also fixed in 2.9.1)
- Match the allowed URL schemes given to the `Pdf` constructor without regard to case; an uppercase scheme such as `HTTPS` never matched, so its URLs were saved as inline content

## 2.10.1 - 2026-12-21
### Security
- Treat `file://` values of `stylesheet` and `attachment` like any other scheme missing from the allow-list: they are saved as inline content instead of being passed to WeasyPrint, which read the local file and embedded it as an attachment (GHSA-cx6c-r9xv-pxr8). Use the plain path, or add `file` to the allowed schemes.
- Pass `attachment` URLs to WeasyPrint instead of downloading them in PHP, like `stylesheet` URLs: the download followed redirects, ignored WeasyPrint's `allowed-protocols`, `no-http-redirects` and `timeout` options, and read the whole response into memory (GHSA-cx6c-r9xv-pxr8). An unreadable URL is now reported by WeasyPrint, and fails the generation only with `fail-on-http-errors`.
- Stop probing `stylesheet` and `attachment` values that are UNC paths (`\\host\share\file`, `//host/share/file`) with `is_file()`, which on Windows connected to the host over SMB (GHSA-cx6c-r9xv-pxr8). Such values are now treated as inline content.
- Reject an output path that is a dangling symbolic link; WeasyPrint wrote through it, creating the file the link pointed to.

## 2.10.0 - 2026-12-21
### Deprecated
- Option values that 3.0 rejects: anything but an integer for `dpi`, `jpeg-quality` and `timeout` (decimals such as `'300.0'` included), anything but a string or a list of strings for `stylesheet`, `attachment`, `attachment-relationship`, `xmp-metadata` and `optimize-size`, and anything but a string or a number for the other options. This includes `false` and empty arrays to turn off an option that takes a value: use `null`. Each one triggers a silenced `E_USER_DEPRECATED`
- Relying on `setTimeout()` and `disableTimeout()` to set WeasyPrint's `timeout` option: in 3.0 they set only the process timeout. Set the `timeout` option as well to keep WeasyPrint's limit

## 2.9.1 - 2026-12-20
### Fixed
- Stop the shutdown handler from keeping every generator in memory until the end of the script, which leaked memory and delayed temporary file cleanup in long-running processes

### Security
- Fix potential argument injection through boolean options (`quiet`, `pdf-forms`, ...): they now accept only `true`, `false` or `null` and throw an `InvalidArgumentException` otherwise, so a string value can no longer add WeasyPrint arguments such as `--attachment` (GHSA-c8gw-73m2-px9r, reported by [@adityasunny06help-coder](https://github.com/adityasunny06help-coder))

## 2.9.0 - 2026-11-30
### Added
- New `Pdf::getVersion()` method returning the WeasyPrint version number (e.g. `70.0`, usable with `version_compare()`) and `Pdf::getInfo()` method returning the output of `weasyprint --info`, as forward-compatible replacements for the `version` and `info` options removed in 3.0
- New `getTemporaryFiles()` method returning the paths of the generator's temporary files

### Deprecated
- The `format` and `resolution` options, no longer supported by WeasyPrint 53+, and the `info` and `version` options, which make WeasyPrint exit without writing a PDF; use `Pdf::getInfo()` and `Pdf::getVersion()`. Enabling them triggers a silenced `E_USER_DEPRECATED`; they are removed in 3.0
- Direct access to the public `$temporaryFiles` property, which becomes private in 3.0; use `getTemporaryFiles()`
- `Exception\UnsupportedWeasyPrintVersionException`, which the library never throws, and the protected `Pdf::$optionsWithContentCheck` property; both are removed in 3.0

### Security
- Create temporary HTML, stylesheet and attachment files exclusively with `0600` permissions, and the `getOutput()` PDF with an owner-only umask, so other local users cannot read them in a shared temporary folder
- Keep the permissions of an existing output file when it is overwritten; WeasyPrint recreated it with the default permissions, which could make a restricted file world-readable
- Stop probing `stylesheet` and `attachment` values that use a stream wrapper (`ftp://`, `phar://`, ...) with `is_file()`, which connected to the remote host, or deserialized PHAR metadata on PHP 7.4, before the scheme allow-list applied. Such values are now always treated as inline content unless their scheme is allowed; `file://` URLs and plain paths keep working (GHSA-vmw3-jm66-62px, reported by [@iefken](https://github.com/iefken))
- Log only the names of the configured environment variables, not their values, which may hold credentials

## 2.8.1 - 2026-11-23
### Security
- Fix potential shell-command and argument injection through the deprecated `format` option: `buildCommand()` now shell-escapes its value like every other string option (GHSA-5r93-r643-596r)

## 2.8.0 - 2026-11-23
### Added
- Support PHP 8.6

## 2.7.0 - 2026-06-03
### Added
- Support WeasyPrint 69.0 new `--output-intent` option

## 2.6.0 - 2026-05-25
### Security
- Fix potential SSRF and local file disclosure: option URLs are fetched server-side only when their scheme is allowed (`http`, `https` by default, configurable via the new `$allowedSchemes` constructor argument)
- Fix potential arbitrary file deletion at shutdown: `removeTemporaryFiles()` now only deletes files located inside the temporary folder
- Fix PHAR deserialization via the output filename (CVE-2023-28115 case-insensitive bypass): the output path is now validated against a scheme allow-list instead of a case-sensitive `phar://` check

## 2.5.1 - 2026-05-25
### Security
- Fix potential shell-command injection through the WeasyPrint binary path: `buildCommand()` now verifies the binary is executable on the unescaped path and shell-escapes it before use
- Update `symfony/process` minimal version to mitigate [CVE-2026-24739](https://github.com/advisories/GHSA-r39x-jcww-82v6)

## 2.5.0 - 2026-04-03
### Added
- Support WeasyPrint options (`--info`, `--quiet`, `--verbose`, `--debug`, `--version`, `--no-http-redirects`, `--fail-on-http-errors`)

## 2.4.0 - 2026-01-20
### Added
- Support WeasyPrint 68.0 new `--attachment-relationship` and `--xmp-metadata` options

## 2.3.0 - 2025-12-02
### Added
- Support WeasyPrint 67.0 new `--allowed-protocols` option
- Support Symfony 8.0
- More tests

## 2.2.0 - 2025-11-19
### Added
- Support PHP 8.5
- More tests

## 2.1.0 - 2025-07-24
### Added
- Support WeasyPrint 66.0 new `--pdf-tags` option

## 2.0.0 - 2025-04-10
### Added
- Add `--timeout` option to the WeasyPrint command-line call by default. This improves consistency with the internal process timeout already applied by Symfony Process. If you're running WeasyPrint inside a worker, queue, or other timeout-managed environment, you can disable it using `$pdf->disableTimeout()` or `$pdf->setTimeout(null)`. (#15)
- Add `disableTimeout()` method to easily disable the new CLI timeout behavior

### Security
- Update `symfony/process` minimal version to mitigate [CVE-2024-51736](https://github.com/advisories/GHSA-qq5c-677p-737q)

## 1.5.0 - 2024-11-04
### Added
- Support WeasyPrint 63.0 new `--srgb` option
- Add support for PHP 8.4

## 1.4.0 - 2023-11-20
### Changed
- Add support for Symfony 7.0 and PHP 8.3

## 1.3.0 - 2023-10-07
### Added
- Support WeasyPrint 60.0 new `--timeout` option

## 1.2.0 - 2023-05-11
### Added
- Support WeasyPrint 59.0b1 new options

## 1.1.1 - 2023-04-27
### Security
- Implement countermeasures for CVE-2023-28115

## 1.1.0 - 2023-04-03
### Added
- Support WeasyPrint 58 new option (`--pdf-forms`)
### Changed
- Always pass through timeout when creating a process (#7)

## 1.0.1 - 2023-01-17
### Fixed
- Fix logging of errors

## 1.0.0 - 2023-01-16
### Fixed
- Fix handling of repeatable options (attachment and stylesheet)

### Changed
- Bump symfony/process up to ^6.2

### Removed
- Remove Image class
- Remove Version class
- Remove support for Symfony 4.4

## 0.13.0 - 2023-01-16
### Added
- Support WeasyPrint 56 new options

### Deprecated
- Deprecate image generator
- Deprecate Version class

## 0.12.0 - 2022-12-09
### Changed
- Add support for PHP 8.2

## 0.11.0 - 2022-02-28
### Changed
- Bump symfony/process up to ^6.0 and psr/log up to ^3.0

## 0.10.1 - 2021-12-29
### Fixed
- Refactor tests to use `onlyMethods()`

## 0.10.0 - 2021-12-29
### Changed
- Unset `--format` option in `Pdf` class which is deprecated in WeasyPrint 53 and removed in WeasyPrint 54

## 0.9.0 - 2021-07-16
### Added
- First public release
