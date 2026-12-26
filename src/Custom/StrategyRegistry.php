<?php

declare(strict_types=1);

namespace AppDimens\Custom;

use AppDimens\AppDimensException;

/** The custom strategies of an application. An object of yours and not global state, so requests never mix. */
final class StrategyRegistry
{
    /** @var array<string, ScalingStrategy> */
    private array $strategies = [];
    private ?ScalingStrategy $default = null;

    /**
     * Adds every strategy of a document and applies its `default`. When the document has an error nothing changes.
     *
     * @param string|array<mixed> $document JSON text, or the same structure as a PHP array
     *
     * @return array<string, ScalingStrategy>
     */
    public function load(string|array $document): array
    {
        $parsed = Document::parse($document, $this->find(...));
        $this->strategies = array_replace($this->strategies, $parsed->strategies);
        if ($parsed->default !== null) {
            $this->default = $this->get($parsed->default);
        }

        return $parsed->strategies;
    }

    public function add(ScalingStrategy $strategy): void
    {
        $this->strategies[$strategy->id] = $strategy;
    }

    /** Registered strategies first, then built-ins and presets. */
    public function find(string $id): ?ScalingStrategy
    {
        return $this->strategies[$id] ?? BuiltIn::find($id);
    }

    public function get(string $id): ScalingStrategy
    {
        return $this->find($id) ?? throw new AppDimensException(sprintf(
            'there is no strategy "%s" (registered: %s)',
            $id,
            implode(', ', array_keys($this->strategies)) ?: 'none',
        ));
    }

    /** A strategy, its id, a text formula, or null for the default. */
    public function pick(ScalingStrategy|string|null $strategy): ScalingStrategy
    {
        if ($strategy === null) {
            return $this->default ?? $this->get('scaled');
        }
        if ($strategy instanceof ScalingStrategy) {
            return $strategy;
        }
        // A lone word is an id, so that a typing error says "no such strategy".
        return $this->find($strategy)
            ?? (preg_match('/^[\w-]+$/D', $strategy) === 1 ? $this->get($strategy) : ScalingStrategy::formula($strategy));
    }

    public function setDefault(ScalingStrategy|string|null $strategy): void
    {
        $this->default = $strategy === null ? null : $this->pick($strategy);
    }

    /** @return array<string, ScalingStrategy> registered strategies, by id */
    public function all(): array
    {
        return $this->strategies;
    }

    public function toJson(int $flags = 0): string
    {
        return Document::toJson($this->strategies, $this->default?->id, $flags);
    }
}
