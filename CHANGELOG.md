# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog(https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning(https://semver.org/spec/v2.0.0.html).

## Unreleased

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
