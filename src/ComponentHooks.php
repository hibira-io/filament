<?php

namespace Hibira\Filament;

use Closure;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Throwable;

/**
 * Adds markup to the end of other packages' Livewire components, such as a
 * calendar widget or a comments thread, so it can use the component's $wire.
 *
 * Render hooks can't do this: they render in the page, and widgets and
 * comment threads are components of their own, often loaded lazily.
 */
class ComponentHooks
{
    /** @var array<string, Closure(Component): ?string> */
    protected array $hooks = [];

    protected bool $listening = false;

    /**
     * Adds markup to every component the callback returns markup for. A
     * second add() with the same name replaces the first.
     *
     * @param  Closure(Component): ?string  $markup
     */
    public function add(string $name, Closure $markup): void
    {
        $this->hooks[$name] = $markup;

        if ($this->listening || ! function_exists('Livewire\\on')) {
            return;
        }

        $this->listening = true;

        \Livewire\on('render', function ($component) {
            if (! $component instanceof Component || $this->hooks === []) {
                return null;
            }

            return function ($html) use ($component) {
                return is_string($html) ? $this->append($component, $html) : $html;
            };
        });
    }

    public function forget(string $name): void
    {
        unset($this->hooks[$name]);
    }

    /** The component's HTML with the markup of every matching hook inside its root element. */
    public function append(Component $component, string $html): string
    {
        $markup = '';

        foreach ($this->hooks as $name => $hook) {
            try {
                $markup .= (string) $hook($component);
            } catch (Throwable $e) {
                Log::warning("Hibira {$name}: ".$e->getMessage());
            }
        }

        if ($markup === '') {
            return $html;
        }

        // Livewire components have one root element: go just inside its end.
        if (! preg_match('/<\/[a-zA-Z][a-zA-Z0-9-]*>\s*$/', $html, $match, PREG_OFFSET_CAPTURE)) {
            return $html;
        }

        $at = $match[0][1];

        return substr($html, 0, $at).$markup.substr($html, $at);
    }
}
