<?php

namespace Hibira\Filament;

use Closure;
use Illuminate\Database\Eloquent\Model;
use ReflectionProperty;
use Throwable;

/**
 * Finds Kanban board pages and the model their cards are.
 *
 * Works with the boards of relaticle/flowforge, mokhosh/filament-kanban and
 * asignua/filament-kanban without depending on any of them, and with any
 * other page that defines getHibiraKanbanModel().
 */
class LiveKanban
{
    /** Flowforge board pages and Livewire boards. */
    public const FLOWFORGE = 'Relaticle\\Flowforge\\Contracts\\HasBoard';

    /** mokhosh/filament-kanban board pages. */
    public const MOKHOSH = 'Mokhosh\\FilamentKanban\\Pages\\KanbanBoard';

    /** asignua/filament-kanban: its trait, used by its board and resource pages. */
    public const ASIGN = 'Asignua\\FilamentKanban\\Concerns\\InteractsWithKanban';

    public const ASIGN_REALTIME = 'Asignua\\FilamentKanban\\Support\\Realtime';

    /** Whether the page is a Kanban board this plugin knows. */
    public static function isBoard(?object $page): bool
    {
        if ($page === null) {
            return false;
        }

        return method_exists($page, 'getHibiraKanbanModel')
            || $page instanceof (self::FLOWFORGE)
            || $page instanceof (self::MOKHOSH)
            || in_array(self::ASIGN, class_uses_recursive($page), true);
    }

    /**
     * The model of the board's cards, or null when it can't be told.
     *
     * @return class-string<Model>|null
     */
    public static function modelFor(object $page): ?string
    {
        try {
            $model = match (true) {
                method_exists($page, 'getHibiraKanbanModel') => $page->getHibiraKanbanModel(),
                $page instanceof (self::FLOWFORGE) => $page->getBoard()->getQuery()?->getModel(),
                // asign's kanbanModel() also covers its resource pages.
                method_exists($page, 'kanbanModel') => Closure::bind(function () {
                    return static::kanbanModel();
                }, null, $page::class)(),
                default => static::staticModel($page),
            };
        } catch (Throwable) {
            return null;
        }

        if ($model instanceof Model) {
            $model = $model::class;
        }

        return is_string($model) && is_subclass_of($model, Model::class) ? $model : null;
    }

    /**
     * Whether the board already refreshes itself when cards change, as
     * asign's boards do with their realtime option on. Then only the
     * dragging and "moved by" hints are added.
     */
    public static function refreshesItself(object $page): bool
    {
        if (! in_array(self::ASIGN, class_uses_recursive($page), true) || ! class_exists(self::ASIGN_REALTIME)) {
            return false;
        }

        try {
            return (bool) (self::ASIGN_REALTIME)::enabled();
        } catch (Throwable) {
            return false;
        }
    }

    /** mokhosh's boards name the model in a static $model property. */
    protected static function staticModel(object $page): ?string
    {
        if (! property_exists($page, 'model')) {
            return null;
        }

        $property = new ReflectionProperty($page, 'model');

        if (! $property->isStatic() || ! $property->isInitialized()) {
            return null;
        }

        $value = $property->getValue();

        return is_string($value) ? $value : null;
    }
}
