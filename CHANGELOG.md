# Changelog

## Unreleased

## [1.0.0] - 2026-12-28

### Added

- New showcase examples (`examples/sticky-notes.php`, `examples/task-manager.php`, `examples/typography-lab.php`, and `examples/vector-studio.php`) with macOS and Linux GTK3 layout polish.
- Parallel PHPUnit execution via `brianium/paratest` (`composer test`, `composer test:unit`, `composer test:all`, and `composer smoke`), keeping `composer test:serial` for sequential runs.
- Infection mutation testing configuration (`infection.json5`), composer scripts (`composer mutate`, `composer mutate:diff`, and `composer mutate:tier-a`), and mutation testing CI workflows.

### Changed

- Standardized typed widget getters on bare-noun names by removing the `get*` prefixes and hiding the raw C out-parameter methods from generated classes: `Window::contentSize()`, `Window::position()`, `Window::cornerStyle()`, `ColorButton::color()`, `FontButton::font()`, and `DateTimePicker::value()`.
- Unified `MenuItem` click handling on a single `MenuItem::onClicked(callable $cb): static` callback receiving only `MenuItem`, and renamed the optional inline callback parameter on `Menu::appendItem()`, `Menu::appendCheckItem()`, `Menu::appendPreferencesItem()`, and `Menu::appendAboutItem()` from `$onClick` to `$onClicked`.
- Converted `TextStyle` to a `final readonly` class with typed `public ?Color $color` and `public ?Color $background` properties (constructors and `with()` still accept `Color|array|null`).
- Made `StrokeParams` immutable with `public readonly` properties and `withThickness()`, `withCap()`, `withJoin()`, `withMiterLimit()`, and `withDashed()` builders (replacing mutable `thickness()`, `cap()`, `join()`, `miterLimit()`, and `dashed()`), and cached its native C struct across draws.
- Made `Attribute::__construct()` private in favor of its typed static factories, and required explicit `$start` and `$end` byte offsets on `AttributedString::setAttribute()`.
- Changed `Image::handle()` to return a non-nullable `\FFI\CData` and throw `LogicException` after `free()` (matching `Control`, `TableModel`, and drawing/text owners; check `Image::isFreed()` beforehand).
- Standardized internal FFI struct marshaling on `@internal toCData()` across `Brush`, `StrokeParams`, `Matrix`, and `FontDescriptor`.
- Hardened CI, static analysis, and native sanitizer checks by extracting `LIBUI_REF` dynamically from `build-libui.sh`, enabling `ext-gd` in CI, analyzing `examples/` with PHPStan, failing PHPUnit on warnings, deprecations, and notices, and expanding the native ASan/UBSan ownership fixture.

### Fixed

- Validated `Table` model column bounds and matching `TableValueType`s in `Table::__construct()` and every `append*Column()` method to prevent native union type-confusion crashes, guarded `TableModel` `CellValue` exceptions with safe non-`NULL` typed fallbacks on String/Int/Image columns, clamped negative `NumColumns`/`NumRows` returns, and validated column/row bounds across `Table` and `TableModel` row notifications.
- Prevented `DrawContext` use-after-free and native teardown aborts by forbidding cloning and tracking/unwinding `save()`/`restore()` depth, and validated `Brush` gradient stops/radius, `StrokeParams` thickness/miter/dashes, `FontDescriptor`/`Attribute` sizes, `TextLayout` finite widths, and 4-byte printable ASCII `OpenTypeFeatures` tags.
- Snapped intermediate OS font weights to the nearest `TextWeight` enum case in `FontDescriptor::fromCData()` and wrapped `FontButton::font()` in `try`/`finally` so `uiFreeFontButtonFont()` always runs on error.
- Enforced descendant ownership and automatic native titlebar clearing on detach/destroy in `Window::setTitlebar()`, validated `Window::run()` and `App::run()` preconditions before entering `try`/`finally` teardown so failures never uninit an active session, and rejected malformed UTF-8 or embedded NUL bytes on native string inputs via `Ffi::assertUtf8()`.
- Guarded remaining native abort and crash paths across `ProgressBar::setValue()` (`-1..100`), `Area::setSize()`/`scrollTo()` (scrolling areas and non-negative finite sizes), `Grid::append()`/`insertAt()` (positive spans), `Slider` (`min !== max`), `Menu` (duplicate Quit/Preferences/About items), `MenuItem::checked()`/`setChecked()` (check items only), `Ffi::timer()` (non-negative delay), `Image` 32-bit C `int` bounds, and full exception guarding around `Area` callback marshaling.
- Fixed a native macOS `uiAttribute` leak in `applyFontAttributes()` (`darwin/attrstr.m` passed `range.length = 0` instead of `n` when stripping temporary combined font attributes), updated `LIBUI_REF` to the patched fork commit, and rebuilt and notarized the universal macOS `lib/darwin/libui.dylib`.
- Fixed native Windows DirectWrite `uiAttribute` leaks and an `underlineColorAttr` slot bug in `windows/attrstr.cpp` (`combinedEffectsAttr::setAttribute()`, `addEffectAttributeToRange()`, and `applyEffectsAttributes()`), mirrored in `patches/windows-attrstr-leak.patch`, pinned in `LIBUI_REF`, and shipped in the rebuilt `lib/windows-x86_64/libui.dll`.
- Fixed Windows `Clipboard::copy()` / `paste()` corrupting CRLF sequences and appending a trailing newline by opening pipes in binary mode (`wb`/`rb`) and writing raw clipboard output via `[Console]::Write(...)`.
- Fixed Linux GTK test suite issues so GUI tests run reliably under `xvfb-run`.

### Removed

- Removed `Libui\Generated\Ui`; use `Libui\Dialogs` (`$window->dialogs()` or `Dialogs::for($window)`) for dialogs and file/folder choosers.
- Removed deprecated, duplicate, and throw-only methods across widgets, tables, drawing, and text: `Window::getContentSize()`, `Window::getPosition()`, `Window::getCornerStyle()`, `ColorButton::getColor()`, `FontButton::getFont()`, `DateTimePicker::getValue()` (plus raw `DateTimePicker::time()` and `setTime()`), `MenuItem::onClick()`, `MenuItem::fromGenerated()`, `Table::setRowBackground()` (pass `rowBackgroundModelColumn` to the constructor instead), `TableModelDelegate::cellEditable()`, `AttributedString::delete_()` (use `delete()`), `AttributedString::len()` (use `length()`), `TextLayout::extentsCData()` (use `extents()`), `TextStyle::colorValue()` and `backgroundValue()`, `Attribute::fromColor()`, `Attribute::backgroundFromColor()`, `Attribute::getStart()`, and `Attribute::getEnd()`, `Matrix::setIdentity()` (use `reset()`) and `Matrix::addr()`, `FontDescriptor::addr()`, `FontDescriptor::handle()`, and no-op `FontDescriptor::free()`, `Path::addRectangle()` (use `rect()`) and `Path::newFigureWithArc()` (use `arc()`), and `DrawContext::text()` (use `drawText()`).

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

[1.0.0]: https://github.com/HelgeSverre/libui/compare/v0.9.0...v1.0.0
[0.9.0]: https://github.com/HelgeSverre/libui/compare/v0.8.1...v0.9.0
[0.8.1]: https://github.com/HelgeSverre/libui/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/HelgeSverre/libui/compare/v0.7.1...v0.8.0

Earlier releases: [GitHub release history](https://github.com/HelgeSverre/libui/releases).
