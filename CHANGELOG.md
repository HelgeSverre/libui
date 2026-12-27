# Changelog

## Unreleased

## [0.9.0] - 2026-12-28

### Added

- `DrawContext` shortcuts (`fillRoundedRect()`, `strokeRoundedRect()`, `drawLine()`, `drawText()`), `Path::rect()`, and `Brush|Color` support on `fill()`, `stroke()`, `fillPath()`, and `strokePath()`.
- `Attribute::color()` and `Attribute::background()` now accept a `Color` directly (keeping `fromColor()` and `backgroundFromColor()` for backwards compatibility), plus fluent `$this` returns on `Area::queueRedrawAll()`, `Area::setSize()`, `Area::scrollTo()`, and `Image::append()`, and a `Window::cornerStyle()` alias.
- `Matrix::invertible()`, `Matrix::transformPoint()`, `Matrix::transformSize()`, and safe cloning via `__clone()`.
- `AreaKeyEvent::extKey(): ?ExtKey` and `hasModifier()` on `AreaKeyEvent`, `AreaMouseEvent`, and `AreaScrollEvent`.
- `Attribute::features(OpenTypeFeatures)`, `Attribute::underlineColor(..., ?Color)`, `OpenTypeFeatures::remove()`, `AttributedString::text()` and `delete()`, `FontDescriptor::systemDefault()` and `__clone()`, `TextLayout::setAlign()`, `align()`, and `font()`, plus `TextStyle::merge()`, `colorValue()`, and `backgroundValue()`.
- `Build::group()`, `Build::tabs()`, `Build::stretchy()` support inside `Build::form()`, and `$hasMenubar` parameter on `Build::window()`.
- Optional constructor flags on `Form(bool $padded = false)`, `Grid(bool $padded = false)`, `Group(string $title, bool $margined = false)`, `$margined` parameter on `Tab::pages()`, and optional `?callable $onClick` on `Menu::appendPreferencesItem()` and `Menu::appendAboutItem()`.
- `DateTimePicker` now implements `HasValue` (`value()`/`setValue()`) for bulk `Form` binding.
- `Table::ALWAYS_EDITABLE` and `Table::NEVER_EDITABLE` constants, `Table::columnWidth()`, and optional `?int $colorModelColumn` on `Table::appendImageTextColumn()` and `Table::appendCheckboxTextColumn()`.
- `Image::isFreed()`, `Ffi::isMainRunning()`, and `Loop::reset()` helpers.

### Fixed

- Guard `Menu::append*()` against calls after a `Window` exists, and throw `LogicException` when registering `onClick()`/`onClicked()` on the platform Quit item instead of aborting in libui.
- Compose user-registered `Window::onClosing()` callbacks cleanly inside `Window::run()` and `App::run()` so close vetoes are respected.
- Keep `Window::getContentSize()` fallback in sync after `Window::setContentSize()`, fix `Window::keepAbove()` return type to `bool`, and allow `Window::setTitlebar(?Control)` to accept `null`.
- Track `Loop::isRunning()` accurately across `Ffi::main()`, `Window::run()`, and `App::run()`, and clean up native paths/layouts in `try`/`finally` blocks.
- Work around libui-ng's `uiOpenTypeFeaturesRemove` memmove bug (including numeric 4-character tags) by rebuilding the native bag when removing non-final sorted tags.
- Merge `RichText` run styles on top of the default style so partial overrides inherit base font/color properties.
- Assert alive in `Form::values()` / `Form::setValues()` and clear tracked fields in `markDestroyed()`, invoke `TableModel::cellValueChanged()` after `setCellValue()`, validate positive finite dimensions in `Image::__construct()` and throw `LogicException` in `Image::append()` on freed images, normalize non-sequential `$dashes` keys in `StrokeParams`, and preserve raw newlines in Windows `Clipboard::paste()` via `Get-Clipboard -Raw`.
- Handle PHP FFI `const char *` string auto-marshaling cleanly in `Ffi::borrowedString()` and `AttributedString::text()`, and report the exact expected relative library path in `Ffi::libPath()` missing-library errors.
- Type `Generated\Ui` window parameters as `Libui\Window` and preserve callable parameter types for FFI callback typedefs in `Generated\FfiFunctions` and `stubs/FFI.php`.

### Changed

- Cache immutable `Brush` C structs across repeated draw calls, optimize `Image::fromPng()` RGBA packing with `pack()`, and convert `Color`, `Stop`, `AreaDrawParams`, `AreaKeyEvent`, `AreaMouseEvent`, and `AreaScrollEvent` to `final readonly` classes.
- Document accurate runtime, menu, window, path, and image behavior across `README.md`, `CONTRIBUTING.md`, `docs/GUIDE.md`, `docs/ARCHITECTURE.md`, and `docs/API.md`, move documentation screenshots into `docs/assets/`, omit `__clone()` from generated `docs/API.md`, and standardize `src/` docblocks to US English.
- Align `DrawContext` `$paint` parameter naming on `fill()`, `stroke()`, `fillPath()`, and `strokePath()`, standardize test/example filenames (`tests/WidgetTest.php`, `tests/Fixtures/table-lifecycle.php`, `tests/Support/SwallowFilter.php`, `examples/async-http.php`), and expand CI `generator-drift` checks to cover `stubs/FFI.php` and `docs/API.md`.

## [0.8.1] - 2026-10-14

### Fixed

- Track native control ownership and recursively invalidate descendants; reject stale handles, duplicate parents, ownership cycles, and invalid container indices before native calls.
- Prevent PHP cloning of native owners, which aliases pointers and can cause double frees.
- Destroy tracked controls before releasing models and drawing resources at shutdown; make repeated shutdown safe.
- Reject table-model teardown while a live table still uses it.
- Validate attributed-text ranges, UTF-8 boundaries, and input encoding; free unused attributes and reject repeated ownership transfer.
- Guard expired drawing contexts, finalized paths, and drag/resize operations outside a mouse-down callback.
- Run window cleanup hooks when closing through `App::run()`.
- Claim GTK floating references before destroying never-parented widgets.
- Reject resource construction outside an initialized session, nested main loops, teardown during an active loop, and restarting a shut-down session.
- Remove GTK timer event sources before freeing their callback data at teardown.
- Rebuild native text layouts when changing their width or font, and prevent source strings from being freed while a layout still uses them.
- Guarantee lifecycle teardown after setup errors, reject empty/duplicate-window apps, and run window cleanup hooks once for both native-close and quit-driven shutdown.

## [0.8.0] - 2026-10-14

### Added

- Custom window chrome: borderless windows, resize handles, keep-above state, rounded corners, and custom titlebar controls.
- Mouse-wheel and trackpad events through `AreaDelegate::scroll()` and `AreaScrollEvent`.
- Palette command actions, clickable rows, and scrolling selection.
- Native Windows rendering regression checks in CI.
- `composer notarize` for signing and notarizing rebuilt macOS libraries.

### Fixed

- Color emoji in Windows entry and multiline-entry controls, preserving native editing, selection, scrolling, password masking, and IME composition (#2).
- macOS download policy errors by shipping a Developer ID signed and notarized universal library (#3).
- Markdown preview background on scrolling areas and native attribute leaks during shutdown (#4).
- macOS palette centering, keyboard focus, header dragging, and resizing (#5).
- Window cleanup when quitting without a native close event, and repeated destruction after close.
- Platform-specific `struct tm` allocation, preventing native date-picker calls from corrupting FFI memory on macOS and Linux.

### Changed

- Rebuilt packaged libraries for macOS, Windows x86_64, Linux x86_64, and Linux aarch64 from the pinned maintained native fork.
- Release assets now use the verified packaged binaries, including the notarized macOS library.
- Updated development tooling to PHPStan 2.3.1, PHPUnit 13.4.2, and Mago 1.56.3, with compatible transitive updates. Runtime requirements remain PHP 8.5+ and FFI.

[0.9.0]: https://github.com/HelgeSverre/libui/compare/v0.8.1...v0.9.0
[0.8.1]: https://github.com/HelgeSverre/libui/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/HelgeSverre/libui/compare/v0.7.1...v0.8.0

Earlier releases: [GitHub release history](https://github.com/HelgeSverre/libui/releases).
