<?php

declare(strict_types=1);

namespace Libui;

/**
 * Declarative, fluent constructors for the common container widgets. Layers over
 * the existing public APIs of {@see Box}, {@see Form}, {@see Group}, {@see Tab},
 * and {@see Window} to cut the positional append() boilerplate of an imperative
 * layout.
 *
 * Example:
 *
 *     use Libui\Build;
 *
 *     $form = Build::form([
 *         'Name'  => new Entry(),
 *         'Notes' => Build::stretchy(new MultilineEntry()),
 *     ]);
 *
 *     $layout = Build::vbox(
 *         new Label('Welcome'),
 *         $form,
 *         Build::stretchy(new MultilineEntry()), // grows to fill the box
 *     );
 *
 *     $window = Build::window('Demo', 640, 480, $layout);
 *     $window->run();
 *
 * Children of a box or form may be passed as a bare {@see Control} (non-stretchy)
 * or wrapped to mark them stretchy via {@see Build::stretchy()}.
 */
final class Build
{
    /**
     * Marks a control as stretchy for {@see Build::vbox()}, {@see Build::hbox()},
     * or {@see Build::form()}. The returned shape is an internal marker consumed
     * by those methods — treat it as opaque.
     *
     * @return array{stretchy: true, control: Control}
     */
    public static function stretchy(Control $control): array
    {
        return ['stretchy' => true, 'control' => $control];
    }

    /**
     * Padded vertical box with each child appended in order. A child is either a
     * bare {@see Control} (non-stretchy) or a {@see Build::stretchy()} marker.
     * Padding is on (the sensible layout default); for an unpadded box use
     * `new Box(false)` directly.
     *
     * @param Control|array{stretchy: true, control: Control} ...$children
     */
    public static function vbox(Control|array ...$children): Box
    {
        return self::fill(new Box(true), $children);
    }

    /**
     * Padded horizontal box with each child appended in order. A child is either
     * a bare {@see Control} (non-stretchy) or a {@see Build::stretchy()} marker.
     * For an unpadded box use `Box::horizontal(false)` directly.
     *
     * @param Control|array{stretchy: true, control: Control} ...$children
     */
    public static function hbox(Control|array ...$children): Box
    {
        return self::fill(Box::horizontal(true), $children);
    }

    /**
     * Labeled form built from a `title => control` map, in iteration order.
     * Values may be a bare {@see Control} (non-stretchy) or a
     * {@see Build::stretchy()} marker.
     *
     * @param array<string, Control|array{stretchy: true, control: Control}> $fields
     */
    public static function form(array $fields): Form
    {
        $form = new Form(padded: true);
        foreach ($fields as $title => $field) {
            if ($field instanceof Control) {
                $form->append($title, $field);
            } else {
                $form->appendStretchy($title, $field['control']);
            }
        }

        return $form;
    }

    /**
     * Titled group with its single child set. Margins are on by default.
     */
    public static function group(string $title, Control $child, bool $margined = true): Group
    {
        $group = new Group($title, $margined);
        $group->setChild($child);

        return $group;
    }

    /**
     * Tab container built from a `title => control` map, in iteration order.
     * Margins are on by default for every page.
     *
     * @param array<string, Control> $pages
     */
    public static function tabs(array $pages, bool $margined = true): Tab
    {
        return new Tab()->pages($pages, $margined);
    }

    /**
     * New top-level window with its single child set. Margins are on by default.
     */
    public static function window(
        string $title,
        int $width,
        int $height,
        Control $child,
        bool $margined = true,
        bool $hasMenubar = false,
    ): Window {
        $window = new Window($title, $width, $height, $hasMenubar);
        $window->setMargined($margined);
        $window->setChild($child);

        return $window;
    }

    /**
     * Append each child to $box, honoring the {@see Build::stretchy()} marker.
     *
     * @param array<int, Control|array{stretchy: true, control: Control}> $children
     */
    private static function fill(Box $box, array $children): Box
    {
        foreach ($children as $child) {
            if ($child instanceof Control) {
                $box->append($child);
            } else {
                $box->appendStretchy($child['control']);
            }
        }

        return $box;
    }
}
