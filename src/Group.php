<?php

declare(strict_types=1);

namespace Libui;

/**
 * Group widget. Hand-editable — add convenience methods here.
 * Inherits the generated API from Generated\\Group.
 */
class Group extends Generated\Group
{
    public function __construct(string $title, bool $margined = false)
    {
        parent::__construct($title);
        if ($margined) {
            $this->setMargined(true);
        }
    }
}
