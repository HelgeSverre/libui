<?php

declare(strict_types=1);

namespace Libui;

/**
 * Tab widget. Hand-editable — add convenience methods here.
 * Inherits the generated API from Generated\\Tab.
 */
class Tab extends Generated\Tab
{
    /**
     * Appends a page and marks it margined in one step.
     *
     * @param string $name Label text.
     * @param Control $c Control to append.
     */
    public function appendMargined(string $name, Control $c): static
    {
        $this->append($name, $c);
        $this->setMargined($this->numPages() - 1, true);
        return $this;
    }

    /**
     * Appends an ordered map of pages, keyed by their label.
     *
     * @param array<string, Control> $named Ordered map of title => Control.
     * @param bool $margined When true, marks every appended page as margined.
     */
    public function pages(array $named, bool $margined = false): static
    {
        foreach ($named as $name => $control) {
            if ($margined) {
                $this->appendMargined($name, $control);
            } else {
                $this->append($name, $control);
            }
        }
        return $this;
    }
}
