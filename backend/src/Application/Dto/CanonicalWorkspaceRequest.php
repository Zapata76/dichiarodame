<?php

declare(strict_types=1);

/**
 * Purpose: Validates the complete canonical input shared by stateless fiscal endpoints.
 * Responsibilities:
 * - Decode strict JSON and validate events, prior lots, adjustments, balances, tolerances, and strategy.
 * Boundaries:
 * - Contains no persistence, session, identity, broker parser, or fiscal calculation.
 */

namespace DichiaroDaMe\Application\Dto;

use DichiaroDaMe\Domain\Error\DomainError;
use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Domain\Model\TaxLot;
use DichiaroDaMe\Domain\Value\Decimal;
use DichiaroDaMe\Kernel\Error\ApiError;
use JsonException;
use Throwable;

final class CanonicalWorkspaceRequest
{
    /** @var list<CanonicalEvent> */
    private $events;
    /** @var list<TaxLot> */
    private $openingLots;
    /** @var list<Adjustment> */
    private $adjustments;
    /** @var list<array{scopeId:string,instrumentId:string,quantity:string}> */
    private $openingQuantities;
    /** @var list<array{scopeId:string,instrumentId:string,quantity:string}> */
    private $closingQuantities;
    /** @var list<array{scopeId:string,currency:string,amount:string}> */
    private $openingCash;
    /** @var list<array{scopeId:string,currency:string,amount:string}> */
    private $closingCash;
    /** @var array{quantity:string,cash:string} */
    private $tolerances;
    /** @var LotStrategyInput */
    private $lotStrategy;

    public static function fromJson(string $json): self
    {
        try {
            $decoded = json_decode($json, true, 128, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw new InvalidDomainValue('request', 'JSON object');
            }
            /** @var array<string,mixed> $decoded */
            return self::fromArray($decoded);
        } catch (JsonException $error) {
            throw new ApiError('INVALID_JSON', 'Il payload JSON non è valido.', 400);
        } catch (DomainError $error) {
            throw new ApiError(
                'INVALID_CANONICAL_INPUT',
                'Il payload canonico non rispetta il contratto.',
                422
            );
        } catch (Throwable $error) {
            throw new ApiError(
                'INVALID_CANONICAL_INPUT',
                'Il payload canonico non rispetta il contratto.',
                422
            );
        }
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'schemaVersion',
            'events',
            'openingLots',
            'adjustments',
            'openingQuantities',
            'closingQuantities',
            'openingCash',
            'closingCash',
            'tolerances',
            'lotStrategy',
        ]);
        RecordFields::schemaVersion($data);
        $events = self::parseEvents($data['events']);
        $lots = self::parseLots($data['openingLots']);
        $adjustments = self::parseAdjustments($data['adjustments']);
        $tolerances = self::tolerances($data['tolerances']);
        if (!is_array($data['lotStrategy'])) {
            throw new InvalidDomainValue('lotStrategy', 'strategy object');
        }
        return new self(
            $events,
            $lots,
            $adjustments,
            BalanceInput::quantities($data['openingQuantities'], 'openingQuantities'),
            BalanceInput::quantities($data['closingQuantities'], 'closingQuantities'),
            BalanceInput::cash($data['openingCash'], 'openingCash'),
            BalanceInput::cash($data['closingCash'], 'closingCash'),
            $tolerances,
            LotStrategyInput::fromArray($data['lotStrategy'])
        );
    }

    /**
     * @param list<CanonicalEvent> $events
     * @param list<TaxLot> $openingLots
     * @param list<Adjustment> $adjustments
     * @param list<array{scopeId:string,instrumentId:string,quantity:string}> $openingQuantities
     * @param list<array{scopeId:string,instrumentId:string,quantity:string}> $closingQuantities
     * @param list<array{scopeId:string,currency:string,amount:string}> $openingCash
     * @param list<array{scopeId:string,currency:string,amount:string}> $closingCash
     * @param array{quantity:string,cash:string} $tolerances
     */
    private function __construct(
        array $events,
        array $openingLots,
        array $adjustments,
        array $openingQuantities,
        array $closingQuantities,
        array $openingCash,
        array $closingCash,
        array $tolerances,
        LotStrategyInput $lotStrategy
    ) {
        $this->events = $events;
        $this->openingLots = $openingLots;
        $this->adjustments = $adjustments;
        $this->openingQuantities = $openingQuantities;
        $this->closingQuantities = $closingQuantities;
        $this->openingCash = $openingCash;
        $this->closingCash = $closingCash;
        $this->tolerances = $tolerances;
        $this->lotStrategy = $lotStrategy;
    }

    /** @return list<CanonicalEvent> */
    public function events(): array
    {
        return $this->events;
    }

    /** @return list<TaxLot> */
    public function openingLots(): array
    {
        return $this->openingLots;
    }

    /** @return list<Adjustment> */
    public function adjustments(): array
    {
        return $this->adjustments;
    }

    /** @return list<array{scopeId:string,instrumentId:string,quantity:string}> */
    public function openingQuantities(): array
    {
        return $this->openingQuantities;
    }

    /** @return list<array{scopeId:string,instrumentId:string,quantity:string}> */
    public function closingQuantities(): array
    {
        return $this->closingQuantities;
    }

    /** @return list<array{scopeId:string,currency:string,amount:string}> */
    public function openingCash(): array
    {
        return $this->openingCash;
    }

    /** @return list<array{scopeId:string,currency:string,amount:string}> */
    public function closingCash(): array
    {
        return $this->closingCash;
    }

    public function quantityTolerance(): string
    {
        return $this->tolerances['quantity'];
    }

    public function cashTolerance(): string
    {
        return $this->tolerances['cash'];
    }

    public function lotStrategy(): LotStrategyInput
    {
        return $this->lotStrategy;
    }

    /**
     * @param mixed $items
     * @return list<CanonicalEvent>
     */
    private static function parseEvents($items): array
    {
        return array_map(static function (array $item): CanonicalEvent {
            return CanonicalEvent::fromArray($item);
        }, self::recordArrays($items, 'events', 20000));
    }

    /**
     * @param mixed $items
     * @return list<TaxLot>
     */
    private static function parseLots($items): array
    {
        return array_map(static function (array $item): TaxLot {
            return TaxLot::fromArray($item);
        }, self::recordArrays($items, 'openingLots', 10000));
    }

    /**
     * @param mixed $items
     * @return list<Adjustment>
     */
    private static function parseAdjustments($items): array
    {
        return array_map(static function (array $item): Adjustment {
            return Adjustment::fromArray($item);
        }, self::recordArrays($items, 'adjustments', 1000));
    }

    /**
     * @param mixed $items
     * @return list<array<string,mixed>>
     */
    private static function recordArrays($items, string $field, int $limit): array
    {
        if (
            !is_array($items)
            || array_values($items) !== $items
            || count($items) > $limit
        ) {
            throw new InvalidDomainValue($field, 'bounded record list');
        }
        $records = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidDomainValue($field, 'list of canonical objects');
            }
            /** @var array<string,mixed> $item */
            $records[] = $item;
        }
        return $records;
    }

    /**
     * @param mixed $value
     * @return array{quantity:string,cash:string}
     */
    private static function tolerances($value): array
    {
        if (!is_array($value)) {
            throw new InvalidDomainValue('tolerances', 'quantity and cash object');
        }
        RecordFields::exact($value, ['quantity', 'cash']);
        $quantity = (string) Decimal::fromString(RecordFields::string($value, 'quantity'));
        $cash = (string) Decimal::fromString(RecordFields::string($value, 'cash'));
        if (substr($quantity, 0, 1) === '-' || substr($cash, 0, 1) === '-') {
            throw new InvalidDomainValue('tolerances', 'non-negative decimal strings');
        }
        return ['quantity' => $quantity, 'cash' => $cash];
    }
}
