<?php

declare(strict_types=1);

/**
 * Purpose: Validates the explicit lot-order and cost-allocation contract supplied per request.
 * Boundaries:
 * - Declares mechanics only and contains no annual fiscal rule or infrastructure lookup.
 */

namespace DichiaroDaMe\Application\Dto;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\RecordFields;

final class LotStrategyInput
{
    /** @var string */
    private $strategyId;
    /** @var string */
    private $version;
    /** @var string */
    private $order;
    /** @var int */
    private $costScale;
    /** @var string */
    private $rounding;

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'strategyId',
            'version',
            'order',
            'costScale',
            'rounding',
        ]);
        $strategyId = RecordFields::identifier(
            RecordFields::string($data, 'strategyId'),
            'strategyId'
        );
        $version = RecordFields::string($data, 'version');
        $order = RecordFields::string($data, 'order');
        if (!in_array($order, ['oldest_first', 'newest_first'], true)) {
            throw new InvalidDomainValue('order', 'oldest_first or newest_first');
        }
        $scale = RecordFields::string($data, 'costScale');
        if (preg_match('/^(?:[0-9]|1[0-8])$/D', $scale) !== 1) {
            throw new InvalidDomainValue('costScale', 'integer string zero through eighteen');
        }
        $rounding = RecordFields::string($data, 'rounding');
        if (!in_array($rounding, ['truncate', 'half_up'], true)) {
            throw new InvalidDomainValue('rounding', 'truncate or half_up');
        }
        return new self($strategyId, $version, $order, (int) $scale, $rounding);
    }

    private function __construct(
        string $strategyId,
        string $version,
        string $order,
        int $costScale,
        string $rounding
    ) {
        $this->strategyId = $strategyId;
        $this->version = $version;
        $this->order = $order;
        $this->costScale = $costScale;
        $this->rounding = $rounding;
    }

    public function strategyId(): string
    {
        return $this->strategyId;
    }

    public function version(): string
    {
        return $this->version;
    }

    public function order(): string
    {
        return $this->order;
    }

    public function costScale(): int
    {
        return $this->costScale;
    }

    public function rounding(): string
    {
        return $this->rounding;
    }

    /**
     * @return array<string,string>
     */
    public function toArray(): array
    {
        return [
            'strategyId' => $this->strategyId,
            'version' => $this->version,
            'order' => $this->order,
            'costScale' => (string) $this->costScale,
            'rounding' => $this->rounding,
        ];
    }
}
