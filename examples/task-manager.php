<?php

declare(strict_types=1);

/**
 * Task & Sprint Planner — interactive showcase of libui v0.9.0 data & form APIs.
 *
 * Demonstrates:
 *  - Dynamic TableModelDelegate + TableModel + Table with checkbox, image+text,
 *    inline-editable colored text, read-only colored text, progress bar, and
 *    per-row action button columns using Table::ALWAYS_EDITABLE / NEVER_EDITABLE
 *  - Live TableModelDelegate::cellValueChanged() notifications updating the
 *    status bar, inspector, and Sprint Summary tab
 *  - Sortable column headers (onHeaderClicked / setSortIndicator / sortIndicator),
 *    column width management (setColumnWidth / columnWidth), and row selection
 *    (setSelectionMode / onSelectionChanged / onRowDoubleClicked)
 *  - Programmatic HiDPI RGBA status badge icons via Image::fromRgba() and fluent
 *    Image::append(), plus Image::isFreed() lifecycle tracking
 *  - Bulk Form binding (setValues() / values()) with DateTimePicker::dateOnly()
 *    implementing HasValue alongside Entry, Combobox, Slider, Checkbox, ColorButton
 *  - Grid (appendAt / place), Group (margined), and Tab::pages (margined)
 *
 *   php examples/task-manager.php
 */

require __DIR__ . '/../vendor/autoload.php';

use Libui\Box;
use Libui\Button;
use Libui\Checkbox;
use Libui\Color;
use Libui\ColorButton;
use Libui\Combobox;
use Libui\DateTimePicker;
use Libui\Entry;
use Libui\Ffi;
use Libui\Form;
use Libui\Generated\Enum\SortIndicator;
use Libui\Generated\Enum\TableSelectionMode;
use Libui\Generated\Enum\TableValueType;
use Libui\Grid;
use Libui\Group;
use Libui\Image;
use Libui\Label;
use Libui\Loop;
use Libui\ProgressBar;
use Libui\Separator;
use Libui\Slider;
use Libui\Tab;
use Libui\Table;
use Libui\TableModel;
use Libui\TableModelDelegate;
use Libui\Window;

// ---------------------------------------------------------------------------
// Schema constants (kept in sync across TableModelDelegate and Table columns)
// ---------------------------------------------------------------------------

const PRIORITY_HIGH = 0;

const PRIORITY_MEDIUM = 1;

const PRIORITY_LOW = 2;

const PRIORITY_LABELS = [
    PRIORITY_HIGH => 'High',
    PRIORITY_MEDIUM => 'Medium',
    PRIORITY_LOW => 'Low',
];

// Model column indices
const COL_DONE = 0;

const COL_BADGE_IMAGE = 1;

const COL_STATUS_TEXT = 2;

const COL_STATUS_COLOR = 3;

const COL_TITLE = 4;

const COL_TITLE_COLOR = 5;

const COL_DUE_DATE = 6;

const COL_DUE_COLOR = 7;

const COL_PROGRESS = 8;

const COL_ACTION_TEXT = 9;

const NUM_MODEL_COLUMNS = 10;

// Visual column indices (order appended to Table)
const VIEW_DONE = 0;

const VIEW_STATUS = 1;

const VIEW_TITLE = 2;

const VIEW_DUE_DATE = 3;

const VIEW_PROGRESS = 4;

const VIEW_ACTION = 5;

const VIEW_COLUMN_NAMES = [
    VIEW_DONE => 'Done',
    VIEW_STATUS => 'Status',
    VIEW_TITLE => 'Task',
    VIEW_DUE_DATE => 'Due Date',
    VIEW_PROGRESS => 'Progress',
    VIEW_ACTION => 'Action',
];

const DEFAULT_COLUMN_WIDTHS = [
    VIEW_DONE => 48,
    VIEW_STATUS => 96,
    VIEW_TITLE => 310,
    VIEW_DUE_DATE => 106,
    VIEW_PROGRESS => 104,
    VIEW_ACTION => 82,
];

// ---------------------------------------------------------------------------
// Programmatic HiDPI RGBA status badge renderer (pure PHP, no GD required)
// ---------------------------------------------------------------------------

function clamp01(float $value): float
{
    return max(0.0, min(1.0, $value));
}

function segmentDistance(float $px, float $py, float $ax, float $ay, float $bx, float $by): float
{
    $abx = $bx - $ax;
    $aby = $by - $ay;
    $lenSq = ($abx * $abx) + ($aby * $aby);
    if ($lenSq <= 0.0) {
        return hypot($px - $ax, $py - $ay);
    }

    $t = clamp01(((($px - $ax) * $abx) + (($py - $ay) * $aby)) / $lenSq);

    return hypot($px - ($ax + ($abx * $t)), $py - ($ay + ($aby * $t)));
}

function badgeGlyphCoverage(string $glyph, float $nx, float $ny, float $radius): float
{
    $distNorm = match ($glyph) {
        'done' => min(
            segmentDistance($nx, $ny, -0.44, 0.02, -0.10, 0.34),
            segmentDistance($nx, $ny, -0.10, 0.34, 0.46, -0.32),
        ) - 0.14,
        'high' => min(
            segmentDistance($nx, $ny, 0.0, -0.42, 0.0, 0.05) - 0.13,
            hypot($nx, $ny - 0.36) - 0.13,
        ),
        'medium' => segmentDistance($nx, $ny, -0.36, 0.0, 0.36, 0.0) - 0.14,
        default => abs(hypot($nx, $ny) - 0.32) - 0.13,
    };

    return clamp01(0.5 - ($distNorm * $radius));
}

function renderBadgeRgba(int $size, Color $fill, string $glyph): string
{
    $cx = ($size - 1) / 2.0;
    $cy = ($size - 1) / 2.0;
    $radius = $size * 0.44;
    $borderWidth = max(1.0, $size / 14.0);
    $bytes = '';

    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            $dx = $x - $cx;
            $dy = $y - $cy;
            $distPx = hypot($dx, $dy) - $radius;
            $outerAlpha = clamp01(0.5 - $distPx);

            if ($outerAlpha <= 0.0) {
                $bytes .= "\x00\x00\x00\x00";
                continue;
            }

            // Subtle darker rim so badges remain crisp on both light and dark tables.
            $rimFactor = clamp01(($distPx + $borderWidth) / $borderWidth);
            $shade = 1.0 - (0.18 * $rimFactor);
            $r = $fill->r * $shade;
            $g = $fill->g * $shade;
            $b = $fill->b * $shade;

            $glyphAlpha = badgeGlyphCoverage($glyph, $dx / $radius, $dy / $radius, $radius);
            if ($glyphAlpha > 0.0) {
                $r += (1.0 - $r) * $glyphAlpha;
                $g += (1.0 - $g) * $glyphAlpha;
                $b += (1.0 - $b) * $glyphAlpha;
            }

            $bytes .= pack(
                'C4',
                (int) round(clamp01($r) * 255),
                (int) round(clamp01($g) * 255),
                (int) round(clamp01($b) * 255),
                (int) round($outerAlpha * 255),
            );
        }
    }

    return $bytes;
}

/**
 * Create a 16x16 logical badge Image with both 1x (16x16) and 2x (32x32 HiDPI)
 * RGBA representations using Image::fromRgba() and fluent Image::append().
 */
function makeHiDpiBadge(Color $fill, string $glyph): Image
{
    $rgba1x = renderBadgeRgba(16, $fill, $glyph);
    $rgba2x = renderBadgeRgba(32, $fill, $glyph);

    return Image::fromRgba($rgba1x, 16, 16)->append($rgba2x, 32, 32, 32 * 4);
}

function priorityLabel(int $priority): string
{
    return PRIORITY_LABELS[$priority] ?? 'Medium';
}

function priorityColor(int $priority): Color
{
    return match ($priority) {
        PRIORITY_HIGH => Color::hex('#EF4444'),
        PRIORITY_LOW => Color::hex('#3B82F6'),
        default => Color::hex('#F59E0B'),
    };
}

/**
 * @return list<array{
 *     id: int,
 *     title: string,
 *     priority: int,
 *     dueDate: \DateTimeImmutable,
 *     progress: int,
 *     completed: bool,
 *     tagColor: Color,
 * }>
 */
function seedSprintTasks(\DateTimeImmutable $today): array
{
    return [
        [
            'id' => 1,
            'title' => 'Pin libui-ng v0.9.0 native headers',
            'priority' => PRIORITY_HIGH,
            'dueDate' => $today->modify('-3 days'),
            'progress' => 100,
            'completed' => true,
            'tagColor' => Color::hex('#10B981'),
        ],
        [
            'id' => 2,
            'title' => 'Build HiDPI RGBA status badge icons',
            'priority' => PRIORITY_MEDIUM,
            'dueDate' => $today->modify('-1 day'),
            'progress' => 100,
            'completed' => true,
            'tagColor' => Color::hex('#14B8A6'),
        ],
        [
            'id' => 3,
            'title' => 'Audit overdue contrast on dark mode',
            'priority' => PRIORITY_HIGH,
            'dueDate' => $today->modify('-2 days'),
            'progress' => 50,
            'completed' => false,
            'tagColor' => Color::hex('#EF4444'),
        ],
        [
            'id' => 4,
            'title' => 'Bind DateTimePicker via Form::values()',
            'priority' => PRIORITY_HIGH,
            'dueDate' => $today->modify('+1 day'),
            'progress' => 75,
            'completed' => false,
            'tagColor' => Color::hex('#8B5CF6'),
        ],
        [
            'id' => 5,
            'title' => 'Wire sortable column header indicators',
            'priority' => PRIORITY_MEDIUM,
            'dueDate' => $today->modify('+2 days'),
            'progress' => 50,
            'completed' => false,
            'tagColor' => Color::hex('#3B82F6'),
        ],
        [
            'id' => 6,
            'title' => 'Document Table::ALWAYS_EDITABLE usage',
            'priority' => PRIORITY_MEDIUM,
            'dueDate' => $today->modify('+4 days'),
            'progress' => 25,
            'completed' => false,
            'tagColor' => Color::hex('#F59E0B'),
        ],
        [
            'id' => 7,
            'title' => 'Polish Sprint Summary diagnostics tab',
            'priority' => PRIORITY_LOW,
            'dueDate' => $today->modify('+6 days'),
            'progress' => 0,
            'completed' => false,
            'tagColor' => Color::hex('#6366F1'),
        ],
    ];
}

function buildTasksTable(TableModel $model): Table
{
    $table = new Table($model);
    $table->setSelectionMode(TableSelectionMode::ZeroOrOne);

    $table
        ->appendCheckboxColumn(
            'Done',
            COL_DONE,
            editableModelColumn: Table::ALWAYS_EDITABLE,
        )
        ->appendImageTextColumn(
            'Status',
            COL_BADGE_IMAGE,
            COL_STATUS_TEXT,
            textEditableModelColumn: Table::NEVER_EDITABLE,
            colorModelColumn: COL_STATUS_COLOR,
        )
        ->appendTextColumn(
            'Task',
            COL_TITLE,
            editableModelColumn: Table::ALWAYS_EDITABLE,
            colorModelColumn: COL_TITLE_COLOR,
        )
        ->appendTextColumn(
            'Due Date',
            COL_DUE_DATE,
            editableModelColumn: Table::NEVER_EDITABLE,
            colorModelColumn: COL_DUE_COLOR,
        )
        ->appendProgressBarColumn(
            'Progress',
            COL_PROGRESS,
        )
        ->appendButtonColumn(
            'Action',
            COL_ACTION_TEXT,
            clickableModelColumn: Table::ALWAYS_EDITABLE,
        );

    return $table;
}

function formatTableWidths(Table $table): string
{
    $parts = [];
    foreach (VIEW_COLUMN_NAMES as $column => $name) {
        $parts[] = "{$name}=" . $table->columnWidth($column);
    }

    return implode(', ', $parts);
}

// ---------------------------------------------------------------------------
// Application bootstrap
// ---------------------------------------------------------------------------

Ffi::init();

$today = new \DateTimeImmutable('today');

// Dynamic TableModelDelegate owning the task list, HiDPI badge images, sorting,
// form marshalling, sprint metrics, and live cellValueChanged() notifications.
$delegate = new class(seedSprintTasks($today), $today) extends TableModelDelegate {
    /**
     * @var list<array{
     *     id: int,
     *     title: string,
     *     priority: int,
     *     dueDate: \DateTimeImmutable,
     *     progress: int,
     *     completed: bool,
     *     tagColor: Color,
     * }>
     */
    private array $tasks;

    /** @var array<string, Image> */
    private array $badges;

    private int $nextId;

    private string $lastChangeMessage = '';

    /** @var (callable(int, int, string): void)|null */
    private $onCellChanged = null;

    /**
     * @param list<array{
     *     id: int,
     *     title: string,
     *     priority: int,
     *     dueDate: \DateTimeImmutable,
     *     progress: int,
     *     completed: bool,
     *     tagColor: Color,
     * }> $tasks
     */
    public function __construct(
        array $tasks,
        private readonly \DateTimeImmutable $today,
    ) {
        $this->tasks = $tasks;
        $maxId = 0;
        foreach ($this->tasks as $task) {
            $maxId = max($maxId, $task['id']);
        }
        $this->nextId = $maxId + 1;

        $this->badges = [
            'done' => makeHiDpiBadge(Color::hex('#10B981'), 'done'),
            'high' => makeHiDpiBadge(Color::hex('#DC2626'), 'high'),
            'medium' => makeHiDpiBadge(Color::hex('#D97706'), 'medium'),
            'low' => makeHiDpiBadge(Color::hex('#2563EB'), 'low'),
        ];
    }

    /**
     * Register a UI observer invoked from {@see cellValueChanged()}.
     *
     * @param callable(int, int, string): void $listener
     */
    public function onCellChanged(callable $listener): void
    {
        $this->onCellChanged = $listener;
    }

    public function numColumns(): int
    {
        return NUM_MODEL_COLUMNS;
    }

    public function numRows(): int
    {
        return count($this->tasks);
    }

    public function columnType(int $column): TableValueType
    {
        return match ($column) {
            COL_DONE, COL_PROGRESS => TableValueType::Int,
            COL_BADGE_IMAGE => TableValueType::Image,
            COL_STATUS_COLOR, COL_TITLE_COLOR, COL_DUE_COLOR => TableValueType::Color,
            default => TableValueType::String,
        };
    }

    public function cellValue(int $row, int $column): string|int|Color|Image|null
    {
        $task = $this->tasks[$row] ?? null;
        if ($task === null) {
            return match ($this->columnType($column)) {
                TableValueType::Int => 0,
                TableValueType::Color => null,
                TableValueType::Image => $this->badges['low'],
                TableValueType::String => '',
            };
        }

        $overdue = $this->isOverdue($task);

        return match ($column) {
            COL_DONE => $task['completed'] ? 1 : 0,
            COL_BADGE_IMAGE => $this->badgeForTask($task),
            COL_STATUS_TEXT => $task['completed'] ? 'Done' : priorityLabel($task['priority']),
            COL_STATUS_COLOR => $task['completed'] ? Color::hex('#10B981') : priorityColor($task['priority']),
            COL_TITLE => $task['title'],
            COL_TITLE_COLOR => $task['completed'] ? Color::hex('#8E95A2') : $task['tagColor'],
            COL_DUE_DATE => $task['dueDate']->format('Y-m-d') . ($overdue ? ' !' : ''),
            COL_DUE_COLOR => match (true) {
                $overdue => Color::hex('#EF4444'),
                $task['completed'] => Color::hex('#8E95A2'),
                default => null,
            },
            COL_PROGRESS => $task['progress'],
            COL_ACTION_TEXT => $task['completed'] || $task['progress'] >= 100 ? 'Reopen' : '+25%',
            default => '',
        };
    }

    public function setCellValue(int $row, int $column, mixed $value): void
    {
        if (! array_key_exists($row, $this->tasks)) {
            return;
        }

        if ($column === COL_DONE) {
            $completed = (bool) $value;
            $this->tasks[$row]['completed'] = $completed;
            if ($completed) {
                $this->tasks[$row]['progress'] = 100;
                $this->lastChangeMessage = "Completed \"{$this->tasks[$row]['title']}\" via checkbox";
            } else {
                if ($this->tasks[$row]['progress'] >= 100) {
                    $this->tasks[$row]['progress'] = 75;
                }
                $this->lastChangeMessage = "Reopened \"{$this->tasks[$row]['title']}\" ({$this->tasks[$row]['progress']}%)";
            }
            return;
        }

        if ($column === COL_TITLE) {
            $title = trim((string) $value);
            if ($title !== '') {
                $this->tasks[$row]['title'] = $title;
                $this->lastChangeMessage = "Renamed task inline to \"{$title}\"";
            } else {
                $this->lastChangeMessage = 'Ignored empty inline title';
            }
            return;
        }

        if ($column === COL_ACTION_TEXT) {
            $this->lastChangeMessage = $this->advanceOrReopenRow($row);
        }
    }

    public function cellValueChanged(int $row, int $column): void
    {
        if ($this->onCellChanged !== null) {
            ($this->onCellChanged)($row, $column, $this->lastChangeMessage);
        }
    }

    /**
     * @return array{
     *     id: int,
     *     title: string,
     *     priority: int,
     *     dueDate: \DateTimeImmutable,
     *     progress: int,
     *     completed: bool,
     *     tagColor: Color,
     * }|null
     */
    public function taskAt(int $row): ?array
    {
        return $this->tasks[$row] ?? null;
    }

    public function indexOfTaskId(int $taskId): ?int
    {
        foreach ($this->tasks as $index => $task) {
            if ($task['id'] === $taskId) {
                return $index;
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function formValuesForRow(int $row): ?array
    {
        $task = $this->tasks[$row] ?? null;
        if ($task === null) {
            return null;
        }

        return [
            'Title' => $task['title'],
            'Priority' => $task['priority'],
            'Due Date' => $task['dueDate'],
            'Progress' => $task['progress'],
            'Completed' => $task['completed'],
            'Tag Color' => $task['tagColor'],
        ];
    }

    /** @param array<string, mixed> $values */
    public function updateRowFromFormValues(int $row, array $values): bool
    {
        if (! array_key_exists($row, $this->tasks)) {
            return false;
        }

        $this->tasks[$row] = $this->mergeFormValues($this->tasks[$row], $values);

        return true;
    }

    /** @param array<string, mixed> $values */
    public function addFromFormValues(array $values): int
    {
        $base = [
            'id' => $this->nextId++,
            'title' => 'Untitled task',
            'priority' => PRIORITY_MEDIUM,
            'dueDate' => $this->today->modify('+3 days'),
            'progress' => 0,
            'completed' => false,
            'tagColor' => Color::hex('#2563EB'),
        ];

        $this->tasks[] = $this->mergeFormValues($base, $values);

        return count($this->tasks) - 1;
    }

    /**
     * @return array{
     *     id: int,
     *     title: string,
     *     priority: int,
     *     dueDate: \DateTimeImmutable,
     *     progress: int,
     *     completed: bool,
     *     tagColor: Color,
     * }|null
     */
    public function removeRow(int $row): ?array
    {
        if (! array_key_exists($row, $this->tasks)) {
            return null;
        }

        $removed = $this->tasks[$row];
        array_splice($this->tasks, $row, 1);

        return $removed;
    }

    public function advanceOrReopenRow(int $row): string
    {
        if (! array_key_exists($row, $this->tasks)) {
            return '';
        }

        $task = $this->tasks[$row];
        if ($task['completed'] || $task['progress'] >= 100) {
            $this->tasks[$row]['completed'] = false;
            $this->tasks[$row]['progress'] = 50;

            return "Reopened \"{$task['title']}\" (50%)";
        }

        $nextProgress = min(100, $task['progress'] + 25);
        $this->tasks[$row]['progress'] = $nextProgress;
        if ($nextProgress === 100) {
            $this->tasks[$row]['completed'] = true;

            return "Completed \"{$task['title']}\" (100%)";
        }

        return "Advanced \"{$task['title']}\" to {$nextProgress}%";
    }

    public function toggleDoneRow(int $row): string
    {
        if (! array_key_exists($row, $this->tasks)) {
            return '';
        }

        $completed = ! $this->tasks[$row]['completed'];
        $this->tasks[$row]['completed'] = $completed;
        $this->tasks[$row]['progress'] = $completed ? 100 : min($this->tasks[$row]['progress'], 75);
        $title = $this->tasks[$row]['title'];

        return $completed ? "Marked \"{$title}\" done" : "Marked \"{$title}\" active ({$this->tasks[$row]['progress']}%)";
    }

    public function sortByVisualColumn(int $viewColumn, bool $ascending): void
    {
        $dir = $ascending ? 1 : -1;

        usort($this->tasks, static function (array $a, array $b) use ($viewColumn, $dir): int {
            $cmp = match ($viewColumn) {
                VIEW_DONE => self::compareBoolThenInt($a['completed'], $b['completed'], $a['progress'], $b['progress']),
                VIEW_STATUS => ($a['completed'] ? 99 : $a['priority']) <=> ($b['completed'] ? 99 : $b['priority']),
                VIEW_TITLE => strcasecmp($a['title'], $b['title']),
                VIEW_DUE_DATE => $a['dueDate'] <=> $b['dueDate'],
                VIEW_PROGRESS => $a['progress'] <=> $b['progress'],
                VIEW_ACTION => (100 - $a['progress']) <=> (100 - $b['progress']),
                default => $a['id'] <=> $b['id'],
            };

            return ($cmp !== 0 ? $cmp : $a['id'] <=> $b['id']) * $dir;
        });
    }

    /**
     * @return array{
     *     total: int,
     *     completed: int,
     *     inProgress: int,
     *     overdue: int,
     *     avgProgress: int,
     *     byPriority: array<int, array{total: int, completed: int, avgProgress: int}>,
     * }
     */
    public function sprintStats(): array
    {
        $total = count($this->tasks);
        $completed = 0;
        $inProgress = 0;
        $overdue = 0;
        $progressSum = 0;
        $buckets = [
            PRIORITY_HIGH => ['total' => 0, 'completed' => 0, 'sum' => 0],
            PRIORITY_MEDIUM => ['total' => 0, 'completed' => 0, 'sum' => 0],
            PRIORITY_LOW => ['total' => 0, 'completed' => 0, 'sum' => 0],
        ];

        foreach ($this->tasks as $task) {
            $progressSum += $task['progress'];
            if ($task['completed']) {
                $completed++;
            } elseif ($task['progress'] > 0) {
                $inProgress++;
            }
            if ($this->isOverdue($task)) {
                $overdue++;
            }

            $key = $task['priority'];
            $buckets[$key]['total']++;
            $buckets[$key]['sum'] += $task['progress'];
            if ($task['completed']) {
                $buckets[$key]['completed']++;
            }
        }

        $byPriority = [];
        foreach ($buckets as $key => $bucket) {
            $byPriority[$key] = [
                'total' => $bucket['total'],
                'completed' => $bucket['completed'],
                'avgProgress' => $bucket['total'] > 0 ? (int) round($bucket['sum'] / $bucket['total']) : 0,
            ];
        }

        return [
            'total' => $total,
            'completed' => $completed,
            'inProgress' => $inProgress,
            'overdue' => $overdue,
            'avgProgress' => $total > 0 ? (int) round($progressSum / $total) : 0,
            'byPriority' => $byPriority,
        ];
    }

    public function badgeLifecycleSummary(): string
    {
        $live = 0;
        foreach ($this->badges as $icon) {
            if ($icon->isFreed()) {
                continue;
            }
            $live++;
        }

        $total = count($this->badges);
        $freed = $total - $live;

        return "{$live}/{$total} HiDPI RGBA badges active ({$freed} freed via Image::isFreed())";
    }

    public function freeBadges(): void
    {
        foreach ($this->badges as $icon) {
            if ($icon->isFreed()) {
                continue;
            }
            $icon->free();
        }
    }

    /**
     * @param array{
     *     id: int,
     *     title: string,
     *     priority: int,
     *     dueDate: \DateTimeImmutable,
     *     progress: int,
     *     completed: bool,
     *     tagColor: Color,
     * } $task
     */
    private function isOverdue(array $task): bool
    {
        return ! $task['completed'] && $task['dueDate'] < $this->today;
    }

    /**
     * @param array{
     *     id: int,
     *     title: string,
     *     priority: int,
     *     dueDate: \DateTimeImmutable,
     *     progress: int,
     *     completed: bool,
     *     tagColor: Color,
     * } $task
     */
    private function badgeForTask(array $task): Image
    {
        if ($task['completed']) {
            return $this->badges['done'];
        }

        return match ($task['priority']) {
            PRIORITY_HIGH => $this->badges['high'],
            PRIORITY_LOW => $this->badges['low'],
            default => $this->badges['medium'],
        };
    }

    /**
     * @param array{
     *     id: int,
     *     title: string,
     *     priority: int,
     *     dueDate: \DateTimeImmutable,
     *     progress: int,
     *     completed: bool,
     *     tagColor: Color,
     * } $task
     * @param array<string, mixed> $values
     * @return array{
     *     id: int,
     *     title: string,
     *     priority: int,
     *     dueDate: \DateTimeImmutable,
     *     progress: int,
     *     completed: bool,
     *     tagColor: Color,
     * }
     */
    private function mergeFormValues(array $task, array $values): array
    {
        $title = trim((string) ($values['Title'] ?? $task['title']));
        if ($title !== '') {
            $task['title'] = $title;
        }

        $priority = (int) ($values['Priority'] ?? $task['priority']);
        $task['priority'] = array_key_exists($priority, PRIORITY_LABELS) ? $priority : PRIORITY_MEDIUM;

        $dueDate = $values['Due Date'] ?? null;
        if ($dueDate instanceof \DateTimeImmutable) {
            $task['dueDate'] = $dueDate->setTime(0, 0);
        } elseif ($dueDate instanceof \DateTimeInterface) {
            $task['dueDate'] = \DateTimeImmutable::createFromInterface($dueDate)->setTime(0, 0);
        }

        $completed = (bool) ($values['Completed'] ?? false);
        $progress = max(0, min(100, (int) ($values['Progress'] ?? 0)));
        if ($completed) {
            $progress = 100;
        } elseif ($progress === 100) {
            $completed = true;
        }

        $task['completed'] = $completed;
        $task['progress'] = $progress;

        $color = $values['Tag Color'] ?? null;
        if ($color instanceof Color) {
            $task['tagColor'] = $color;
        }

        return $task;
    }

    private static function compareBoolThenInt(bool $aBool, bool $bBool, int $aInt, int $bInt): int
    {
        $cmp = $aBool <=> $bBool;

        return $cmp !== 0 ? $cmp : $aInt <=> $bInt;
    }
};

$model = new TableModel($delegate);
$table = buildTasksTable($model);

// Mutable UI coordination state shared across event callbacks.
$state = new class {
    public ?int $selectedRow = null;

    public ?int $activeSortColumn = null;

    public bool $syncingForm = false;
};

// --- Status bar widgets ----------------------------------------------------
$statusLabel = new Label('Ready — select a task to inspect, click headers to sort, or edit cells inline.');
$completionPill = new Label('');
$setStatus = static function (string $message) use ($statusLabel): void {
    $statusLabel->setText($message);
};

// --- Inspector panel (bulk Form::setValues / Form::values with DateTimePicker) ---
$inspectorHeader = new Label('Creating new task');
$titleEntry = new Entry();

$priorityCombo = new Combobox();
foreach (PRIORITY_LABELS as $label) {
    $priorityCombo->append($label);
}

// DateTimePicker implements HasValue, so Form::setValues() / Form::values()
// binds \DateTimeImmutable values directly alongside every other input control.
$dueDatePicker = DateTimePicker::dateOnly();

$progressSlider = new Slider(0, 100);
$progressSlider->setHasToolTip(true);
$progressReadout = new Label('0%');
$completedCheckbox = new Checkbox('Mark task completed');
$tagColorButton = new ColorButton();

$progressSlider->onChanged(static function (Slider $slider) use ($state, $progressReadout, $completedCheckbox): void {
    if ($state->syncingForm) {
        return;
    }
    $value = $slider->value();
    $progressReadout->setText("{$value}%");
    $state->syncingForm = true;
    $completedCheckbox->setChecked($value >= 100);
    $state->syncingForm = false;
});

$completedCheckbox->onToggled(static function (Checkbox $checkbox) use ($state, $progressSlider, $progressReadout): void {
    if ($state->syncingForm) {
        return;
    }
    $state->syncingForm = true;
    $nextProgress = $checkbox->checked() ? 100 : min($progressSlider->value(), 75);
    $progressSlider->setValue($nextProgress);
    $progressReadout->setText("{$nextProgress}%");
    $state->syncingForm = false;
});

$inspectorForm = new Form(padded: true)
    ->append('Title', $titleEntry)
    ->append('Priority', $priorityCombo)
    ->append('Due Date', $dueDatePicker)
    ->append('Progress', $progressSlider)
    ->append('Readout', $progressReadout)
    ->append('Completed', $completedCheckbox)
    ->append('Tag Color', $tagColorButton);

$saveButton = new Button('Save Task');
$addButton = new Button('Add as New');
$newBlankButton = new Button('New Blank');
$deleteButton = new Button('Delete Task');

$inspectorActions = new Box(padded: true)
    ->append(
        Box::horizontal(padded: true)
            ->appendStretchy($saveButton)
            ->appendStretchy($addButton),
    )
    ->append(
        Box::horizontal(padded: true)
            ->appendStretchy($newBlankButton)
            ->appendStretchy($deleteButton),
    );

$inspectorBody = new Box(padded: true)
    ->append($inspectorHeader)
    ->append(new Separator())
    ->append($inspectorForm)
    ->append(new Separator())
    ->append($inspectorActions)
    ->appendStretchy(new Box());

$inspectorGroup = new Group('Task Inspector (Form::setValues / values)', margined: true)->setChild($inspectorBody);

// --- Tasks tab toolbar + split pane ---------------------------------------
$advanceSelectedBtn = new Button('Advance +25%');
$toggleDoneBtn = new Button('Toggle Done');
$inspectWidthsBtn = new Button('Read Widths');
$resetWidthsBtn = new Button('Reset Widths');

$toolbar = new Grid(padded: true)
    ->place($advanceSelectedBtn, 0, 0)
    ->place($toggleDoneBtn, 1, 0)
    ->appendAt(new Label(''), left: 2, top: 0, hexpand: true)
    ->place($inspectWidthsBtn, 3, 0)
    ->place($resetWidthsBtn, 4, 0);

$tipLabel = new Label('Tip: Click headers to sort · Check boxes or edit titles inline · Click +25% or double-click a row to advance.');

$leftPane = new Box(padded: true)
    ->append($toolbar)
    ->appendStretchy($table)
    ->append($tipLabel);

$tasksPage = Box::horizontal(padded: true)
    ->appendStretchy($leftPane)
    ->append($inspectorGroup);

// --- Sprint Summary tab (Groups + Form + Grid + live diagnostics) ---------
$overallProgressBar = new ProgressBar();
$totalTasksValue = new Label('0');
$completedTasksValue = new Label('0');
$inProgressTasksValue = new Label('0');
$overdueTasksValue = new Label('0');
$avgProgressValue = new Label('0%');

$overallRow = Box::horizontal(padded: true)
    ->append(new Label('Sprint Completion:'))
    ->appendStretchy($overallProgressBar)
    ->append($avgProgressValue);

$metricsLeftForm = new Form(padded: true)
    ->append('Total Tasks', $totalTasksValue)
    ->append('In Progress', $inProgressTasksValue);

$metricsRightForm = new Form(padded: true)
    ->append('Completed', $completedTasksValue)
    ->append('Overdue', $overdueTasksValue);

$metricsRow = Box::horizontal(padded: true)
    ->appendStretchy($metricsLeftForm)
    ->appendStretchy($metricsRightForm);

$progressBody = new Box(padded: true)
    ->append($overallRow)
    ->append(new Separator())
    ->append($metricsRow);

$progressGroup = new Group('Sprint Progress', margined: true)->setChild($progressBody);

/** @var array<int, ProgressBar> $priorityBars */
$priorityBars = [];
/** @var array<int, Label> $priorityLabels */
$priorityLabels = [];
$priorityGrid = new Grid(padded: true);

$priorityRow = 0;
foreach (PRIORITY_LABELS as $priorityKey => $priorityName) {
    $bar = new ProgressBar();
    $summary = new Label('0/0 done (0%)');
    $priorityBars[$priorityKey] = $bar;
    $priorityLabels[$priorityKey] = $summary;

    // Trailing stretchy empty label absorbs slack width in shorter rows so
    // Cocoa Auto Layout never clips the widest label in a non-expanding Grid column.
    $nameCell = Box::horizontal()
        ->append(new Label("{$priorityName} Priority:"))
        ->appendStretchy(new Label(''));
    $summaryCell = Box::horizontal()
        ->append($summary)
        ->appendStretchy(new Label(''));

    $priorityGrid
        ->place($nameCell, 0, $priorityRow)
        ->appendAt($bar, left: 1, top: $priorityRow, hexpand: true)
        ->place($summaryCell, 2, $priorityRow);
    $priorityRow++;
}

$priorityGroup = new Group('Priority Breakdown', margined: true)->setChild($priorityGrid);

$sortDiagnosticsLabel = new Label('None (default order)');
$widthDiagnosticsLabel = new Label('');
$iconDiagnosticsLabel = new Label('');
$refreshWidthsBtn = new Button('Refresh Column Widths');

$diagForm = new Form(padded: true)
    ->append('Active Sort Header', $sortDiagnosticsLabel)
    ->append('Column Widths (px)', $widthDiagnosticsLabel)
    ->append('RGBA Badge Cache', $iconDiagnosticsLabel);

$diagActions = Box::horizontal(padded: true)
    ->append($refreshWidthsBtn)
    ->appendStretchy(new Label(''));

$diagBody = new Box(padded: true)
    ->append($diagForm)
    ->append(new Separator())
    ->append($diagActions);

$diagGroup = new Group('Table & Image Lifecycle Diagnostics', margined: true)->setChild($diagBody);

$summaryPage = new Box(padded: true)
    ->append($progressGroup)
    ->append($priorityGroup)
    ->append($diagGroup)
    ->appendStretchy(new Box());

// --- Shared state synchronization helpers ----------------------------------
$applyDefaultWidths = static function () use ($table): void {
    foreach (DEFAULT_COLUMN_WIDTHS as $column => $width) {
        $table->setColumnWidth($column, $width);
    }
};

$refreshWidthDiagnostics = static function () use ($table, $widthDiagnosticsLabel): void {
    $widthDiagnosticsLabel->setText(formatTableWidths($table));
};

$refreshSummary = static function () use (
    $delegate,
    $table,
    $state,
    $completionPill,
    $overallProgressBar,
    $totalTasksValue,
    $completedTasksValue,
    $inProgressTasksValue,
    $overdueTasksValue,
    $avgProgressValue,
    $priorityBars,
    $priorityLabels,
    $sortDiagnosticsLabel,
    $iconDiagnosticsLabel,
    $refreshWidthDiagnostics,
): void {
    $stats = $delegate->sprintStats();

    $completionPill->setText("{$stats['completed']}/{$stats['total']} done · {$stats['avgProgress']}% avg · {$stats['overdue']} overdue");

    $overallProgressBar->setValue($stats['avgProgress']);
    $totalTasksValue->setText((string) $stats['total']);
    $completedTasksValue->setText((string) $stats['completed']);
    $inProgressTasksValue->setText((string) $stats['inProgress']);
    $overdueTasksValue->setText((string) $stats['overdue']);
    $avgProgressValue->setText("{$stats['avgProgress']}%");

    foreach ($stats['byPriority'] as $priorityKey => $bucket) {
        $priorityBars[$priorityKey]->setValue($bucket['avgProgress']);
        $priorityLabels[$priorityKey]->setText("{$bucket['completed']}/{$bucket['total']} done ({$bucket['avgProgress']}%)");
    }

    if ($state->activeSortColumn === null) {
        $sortDiagnosticsLabel->setText('None (default order)');
    } else {
        $indicator = $table->sortIndicator($state->activeSortColumn);
        $colName = VIEW_COLUMN_NAMES[$state->activeSortColumn] ?? (string) $state->activeSortColumn;
        $sortDiagnosticsLabel->setText("{$colName} ({$indicator->name})");
    }

    $refreshWidthDiagnostics();
    $iconDiagnosticsLabel->setText($delegate->badgeLifecycleSummary());
};

$updateInspectorMode = static function () use ($delegate, $state, $inspectorHeader, $saveButton, $deleteButton): void {
    $task = $state->selectedRow !== null ? $delegate->taskAt($state->selectedRow) : null;
    if ($task === null) {
        $inspectorHeader->setText('Creating new task');
        $saveButton->disable();
        $deleteButton->disable();

        return;
    }

    $inspectorHeader->setText("Editing Task #{$task['id']} ({$task['progress']}%)");
    $saveButton->enable();
    $deleteButton->enable();
};

$loadInspectorFromRow = static function (int $row) use ($delegate, $state, $inspectorForm, $progressReadout, $updateInspectorMode): void {
    $values = $delegate->formValuesForRow($row);
    if ($values === null) {
        $state->selectedRow = null;
        $updateInspectorMode();

        return;
    }

    $state->syncingForm = true;
    $inspectorForm->setValues($values);
    $progressReadout->setText((string) $values['Progress'] . '%');
    $state->syncingForm = false;

    $updateInspectorMode();
};

$selectRow = static function (?int $row) use ($delegate, $table, $state, $loadInspectorFromRow, $updateInspectorMode): void {
    if ($row === null || $row < 0 || $row >= $delegate->numRows()) {
        $state->selectedRow = null;
        $table->setSelectedRows([]);
        $updateInspectorMode();

        return;
    }

    $state->selectedRow = $row;
    $table->setSelectedRows([$row]);
    $loadInspectorFromRow($row);
};

$prepareNewTaskForm = static function () use ($today, $table, $state, $inspectorForm, $progressReadout, $updateInspectorMode, $setStatus): void {
    $state->selectedRow = null;
    $table->setSelectedRows([]);

    $state->syncingForm = true;
    $inspectorForm->setValues([
        'Title' => '',
        'Priority' => PRIORITY_MEDIUM,
        'Due Date' => $today->modify('+3 days'),
        'Progress' => 0,
        'Completed' => false,
        'Tag Color' => Color::hex('#2563EB'),
    ]);
    $progressReadout->setText('0%');
    $state->syncingForm = false;

    $updateInspectorMode();
    $setStatus('Ready to add a new task — fill the inspector and click "Add as New".');
};

// --- Wire interactive handlers --------------------------------------------

// Live TableModelDelegate::cellValueChanged() observer: updates status bar,
// Sprint Summary tab, and repaints dependent cells (badge, progress, action).
$delegate->onCellChanged(static function (int $row, int $column, string $message) use ($delegate, $model, $state, $loadInspectorFromRow, $refreshSummary, $setStatus): void {
    if ($message !== '') {
        $setStatus($message);
    }

    $repaint = static function () use ($delegate, $model, $state, $row, $loadInspectorFromRow): void {
        if ($row >= 0 && $row < $delegate->numRows()) {
            $model->rowChanged($row);
            if ($state->selectedRow === $row) {
                $loadInspectorFromRow($row);
            }
        }
    };

    if (Loop::isRunning()) {
        Loop::defer($repaint);
    } else {
        $repaint();
    }

    $refreshSummary();
});

$table->onSelectionChanged(static function (Table $t) use ($delegate, $state, $loadInspectorFromRow, $updateInspectorMode, $setStatus): void {
    $rows = $t->selectedRows();
    if ($rows === []) {
        $state->selectedRow = null;
        $updateInspectorMode();

        return;
    }

    $row = $rows[0];
    $state->selectedRow = $row;
    $loadInspectorFromRow($row);

    $task = $delegate->taskAt($row);
    if ($task !== null) {
        $setStatus("Selected #{$task['id']} \"{$task['title']}\" — due {$task['dueDate']->format('Y-m-d')} ({$task['progress']}%)");
    }
});

$table->onRowDoubleClicked(static function (Table $t, int $row) use ($delegate, $model, $selectRow, $refreshSummary, $setStatus): void {
    $message = $delegate->advanceOrReopenRow($row);
    if ($message === '') {
        return;
    }

    $model->rowChanged($row);
    $selectRow($row);
    $refreshSummary();
    $setStatus("Double-click: {$message}");
});

$table->onHeaderClicked(static function (Table $t, int $column) use ($delegate, $model, $state, $selectRow, $refreshSummary, $setStatus): void {
    if (! array_key_exists($column, VIEW_COLUMN_NAMES)) {
        return;
    }

    $selectedTaskId = $state->selectedRow !== null ? $delegate->taskAt($state->selectedRow)['id'] ?? null : null;

    $current = $t->sortIndicator($column);
    $next = $current === SortIndicator::Ascending ? SortIndicator::Descending : SortIndicator::Ascending;

    foreach (array_keys(VIEW_COLUMN_NAMES) as $colIndex) {
        $t->setSortIndicator($colIndex, SortIndicator::None);
    }
    $t->setSortIndicator($column, $next);
    $state->activeSortColumn = $column;

    $delegate->sortByVisualColumn($column, $next === SortIndicator::Ascending);

    $count = $delegate->numRows();
    for ($i = 0; $i < $count; $i++) {
        $model->rowChanged($i);
    }

    if ($selectedTaskId !== null) {
        $newIndex = $delegate->indexOfTaskId($selectedTaskId);
        if ($newIndex !== null) {
            $selectRow($newIndex);
        }
    }

    $direction = $t->sortIndicator($column) === SortIndicator::Ascending ? 'ascending' : 'descending';
    $colName = VIEW_COLUMN_NAMES[$column];
    $refreshSummary();
    $setStatus("Sorted by {$colName} ({$direction})");
});

$advanceSelectedBtn->onClicked(static function () use ($delegate, $model, $state, $loadInspectorFromRow, $refreshSummary, $setStatus): void {
    if ($state->selectedRow === null) {
        $setStatus('Select a task row first to advance its progress.');

        return;
    }

    $message = $delegate->advanceOrReopenRow($state->selectedRow);
    $model->rowChanged($state->selectedRow);
    $loadInspectorFromRow($state->selectedRow);
    $refreshSummary();
    $setStatus($message);
});

$toggleDoneBtn->onClicked(static function () use ($delegate, $model, $state, $loadInspectorFromRow, $refreshSummary, $setStatus): void {
    if ($state->selectedRow === null) {
        $setStatus('Select a task row first to toggle completion.');

        return;
    }

    $message = $delegate->toggleDoneRow($state->selectedRow);
    $model->rowChanged($state->selectedRow);
    $loadInspectorFromRow($state->selectedRow);
    $refreshSummary();
    $setStatus($message);
});

$resetWidthsBtn->onClicked(static function () use ($table, $applyDefaultWidths, $refreshWidthDiagnostics, $setStatus): void {
    $applyDefaultWidths();
    $refreshWidthDiagnostics();
    $setStatus('Reset column widths — ' . formatTableWidths($table));
});

$inspectWidthsBtn->onClicked(static function () use ($table, $refreshWidthDiagnostics, $setStatus): void {
    $refreshWidthDiagnostics();
    $setStatus('Live column widths (px): ' . formatTableWidths($table));
});

$refreshWidthsBtn->onClicked(static function () use ($refreshWidthDiagnostics, $setStatus): void {
    $refreshWidthDiagnostics();
    $setStatus('Refreshed column widths from Table::columnWidth().');
});

$saveButton->onClicked(static function () use ($delegate, $model, $state, $inspectorForm, $loadInspectorFromRow, $refreshSummary, $setStatus): void {
    if ($state->selectedRow === null) {
        return;
    }

    $values = $inspectorForm->values();
    if (trim((string) ($values['Title'] ?? '')) === '') {
        $setStatus('Task title cannot be empty.');

        return;
    }

    if (! $delegate->updateRowFromFormValues($state->selectedRow, $values)) {
        return;
    }

    $model->rowChanged($state->selectedRow);
    $loadInspectorFromRow($state->selectedRow);
    $refreshSummary();

    $task = $delegate->taskAt($state->selectedRow);
    if ($task !== null) {
        $setStatus("Saved #{$task['id']} \"{$task['title']}\" via Form::values() (due {$task['dueDate']->format('Y-m-d')}, {$task['progress']}%)");
    }
});

$addButton->onClicked(static function () use ($delegate, $model, $inspectorForm, $selectRow, $refreshSummary, $setStatus): void {
    $values = $inspectorForm->values();
    if (trim((string) ($values['Title'] ?? '')) === '') {
        $setStatus('Enter a task title before clicking "Add as New".');

        return;
    }

    $newRow = $delegate->addFromFormValues($values);
    $model->rowInserted($newRow);
    $selectRow($newRow);
    $refreshSummary();

    $task = $delegate->taskAt($newRow);
    if ($task !== null) {
        $setStatus("Added #{$task['id']} \"{$task['title']}\" via Form::values() -> TableModel::rowInserted({$newRow})");
    }
});

$newBlankButton->onClicked($prepareNewTaskForm);

$deleteButton->onClicked(static function () use ($delegate, $model, $state, $selectRow, $prepareNewTaskForm, $refreshSummary, $setStatus): void {
    if ($state->selectedRow === null) {
        return;
    }

    $row = $state->selectedRow;
    $removed = $delegate->removeRow($row);
    if ($removed === null) {
        return;
    }

    $model->rowDeleted($row);

    $remaining = $delegate->numRows();
    if ($remaining > 0) {
        $selectRow(min($row, $remaining - 1));
    } else {
        $prepareNewTaskForm();
    }

    $refreshSummary();
    $setStatus("Deleted #{$removed['id']} \"{$removed['title']}\" via TableModel::rowDeleted({$row})");
});

// --- Assemble main window & run -------------------------------------------
$tabs = new Tab()->pages(
    [
        'Tasks' => $tasksPage,
        'Sprint Summary' => $summaryPage,
    ],
    margined: true,
);

$statusBar = Box::horizontal(padded: true)
    ->appendStretchy($statusLabel)
    ->append($completionPill);

$root = new Box(padded: true)
    ->appendStretchy($tabs)
    ->append(new Separator())
    ->append($statusBar);

$window = new Window('PHP libui — Task & Sprint Planner', 1220, 620);
$window->setMargined(true);
$window->setChild($root);

$applyDefaultWidths();
$selectRow(5);
$refreshSummary();

// On GTK3, Table::columnWidth() returns 0 until the window is realized and
// laid out in the event loop; refresh once after startup so Sprint Summary
// immediately shows live pixel widths.
Loop::delay(120, static function () use ($window, $refreshWidthDiagnostics): void {
    if (! $window->isDestroyed()) {
        $refreshWidthDiagnostics();
    }
});

// Window::run() invokes $afterClose after destroying the window/table and just
// before Ffi::uninit() — the safe place to free the TableModel and RGBA Images.
$window->run(afterClose: static function () use ($model, $delegate): void {
    $model->free();
    $delegate->freeBadges();
});
