<?php

declare(strict_types=1);

/**
 * Purpose: Calculates and traces one supported RM income receipt.
 * Boundaries:
 * - Pure annual-tax collaborator; owns no form, transport, storage, or broker logic.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\TaxDetermination;
use DichiaroDaMe\Domain\Value\DecimalMath;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use DichiaroDaMe\Tax\Italy\Common\RmCurrencyConverter;

final class RmOperationCalculator
{
    /** @var ExplicitRoundingService */
    private $rounding;

    /** @var RmCurrencyConverter */
    private $converter;

    /** @var RmWithholdingCalculator */
    private $withholdings;

    /** @param list<CanonicalEvent> $events */
    public function __construct(
        ExplicitRoundingService $rounding,
        RmCurrencyConverter $converter,
        array $events
    ) {
        $this->rounding = $rounding;
        $this->converter = $converter;
        $this->withholdings = new RmWithholdingCalculator($converter, $events);
    }

    /**
     * @param array<string,mixed>|null $classification
     * @param array<string,mixed>|null $link
     * @return array<string,mixed>
     */
    public function calculate(
        CanonicalEvent $event,
        ?array $classification,
        ?array $link,
        string $scenarioId
    ): array {
        $blocker = self::validationBlocker($event, $classification, $link);
        if ($blocker !== null) {
            return self::blocked($event, $classification, $blocker, $scenarioId);
        }
        if ($classification === null || $link === null) {
            throw new \LogicException('Validated RM evidence must be present.');
        }
        $facts = self::paymentFacts($event);
        $treatment = RmPolicy::treatment(self::string($classification, 'category'));
        if ($treatment === null) {
            throw new \LogicException('Validated RM treatment must be supported.');
        }
        try {
            $gross = $this->converter->toEuro(
                $facts['amount'],
                $facts['currency'],
                $facts['paymentDate']
            );
            $withholding = $this->withholdings->calculate($event, $link);
        } catch (InvalidDomainValue $error) {
            return self::blocked(
                $event,
                $classification,
                'RM_EXCHANGE_OR_WITHHOLDING_INVALID',
                $scenarioId
            );
        }
        return $this->completed(
            $event,
            $classification,
            $link,
            $facts,
            $treatment,
            $gross,
            $withholding,
            $scenarioId
        );
    }

    public function isWithholdingUsed(string $fingerprint): bool
    {
        return $this->withholdings->isUsed($fingerprint);
    }

    /**
     * @param array<string,mixed>|null $classification
     * @param array<string,mixed>|null $link
     */
    private static function validationBlocker(
        CanonicalEvent $event,
        ?array $classification,
        ?array $link
    ): ?string {
        if ($classification === null) {
            return 'RM_INCOME_CLASSIFICATION_MISSING';
        }
        $category = self::string($classification, 'category');
        if (RmPolicy::treatment($category) === null) {
            return 'RM_INCOME_CLASSIFICATION_UNSUPPORTED';
        }
        if (
            ($event->eventType() === 'dividend'
                && $category !== 'foreign_dividend_non_qualified')
            || ($event->eventType() === 'interest'
                && $category === 'foreign_dividend_non_qualified')
        ) {
            return 'RM_CATEGORY_EVENT_MISMATCH';
        }
        if (self::string($classification, 'stateCode') === '000') {
            return 'RM_FOREIGN_STATE_MISSING';
        }
        if ($link === null) {
            return 'RM_WITHHOLDING_REVIEW_MISSING';
        }
        $data = $event->toArray();
        $date = $data['paymentDate'] ?? null;
        $money = $data['amount'] ?? null;
        if (!is_string($date) || !is_array($money)) {
            return 'RM_PAYMENT_FACTS_MISSING';
        }
        if (substr($date, 0, 4) !== RmPolicy::TAX_YEAR) {
            return 'RM_PAYMENT_OUTSIDE_TAX_YEAR';
        }
        if (DecimalMath::compare(self::string($money, 'amount'), '0') <= 0) {
            return 'RM_GROSS_INCOME_INVALID';
        }
        return null;
    }

    /**
     * @param array<string,mixed> $classification
     * @param array<string,mixed> $link
     * @param array{paymentDate:string,amount:string,currency:string} $facts
     * @param array{formLine:string,rmTypeCode:?string,rate:string} $treatment
     * @param array{amount:string,snapshotIds:list<string>} $gross
     * @param array{amount:string,snapshotIds:list<string>,fingerprints:list<string>} $withholding
     * @return array<string,mixed>
     */
    private function completed(
        CanonicalEvent $event,
        array $classification,
        array $link,
        array $facts,
        array $treatment,
        array $gross,
        array $withholding,
        string $scenarioId
    ): array {
        $amounts = [
            'grossIncome' => $gross['amount'],
            'foreignWithholding' => $withholding['amount'],
            'substituteTax' => DecimalMath::multiply(
                $gross['amount'],
                $treatment['rate']
            ),
        ];
        $inputs = array_merge([$event->fingerprint()], $withholding['fingerprints']);
        sort($inputs, SORT_STRING);
        $snapshots = array_merge($gross['snapshotIds'], $withholding['snapshotIds']);
        sort($snapshots, SORT_STRING);
        return [
            'status' => 'complete',
            'incomeFingerprint' => $event->fingerprint(),
            'eventType' => $event->eventType(),
            'paymentDate' => $facts['paymentDate'],
            'originalCurrency' => $facts['currency'],
            'category' => self::string($classification, 'category'),
            'stateCode' => self::string($classification, 'stateCode'),
            'formLine' => $treatment['formLine'],
            'rmTypeCode' => $treatment['rmTypeCode'],
            'taxRate' => $treatment['rate'],
            'analyticAmounts' => $amounts,
            'roundedAmounts' => $this->rounded($amounts),
            'classification' => $classification,
            'withholdingLink' => $link,
            'determination' => self::determination(
                $event,
                $inputs,
                $amounts,
                $scenarioId,
                'normalized',
                []
            ),
            'lineage' => RmOperationLineage::complete(
                $classification,
                $inputs,
                $withholding['fingerprints'],
                $snapshots
            ),
            'finding' => null,
        ];
    }

    /**
     * @param array<string,mixed>|null $classification
     * @return array<string,mixed>
     */
    private static function blocked(
        CanonicalEvent $event,
        ?array $classification,
        string $code,
        string $scenarioId
    ): array {
        return [
            'status' => 'blocked',
            'incomeFingerprint' => $event->fingerprint(),
            'eventType' => $event->eventType(),
            'paymentDate' => $event->sortDate(),
            'originalCurrency' => '',
            'category' => $classification === null
                ? 'unclassified'
                : self::string($classification, 'category'),
            'stateCode' => $classification === null
                ? '000'
                : self::string($classification, 'stateCode'),
            'formLine' => '',
            'rmTypeCode' => null,
            'taxRate' => '',
            'analyticAmounts' => [],
            'roundedAmounts' => [],
            'classification' => $classification,
            'withholdingLink' => null,
            'determination' => self::determination(
                $event,
                [$event->fingerprint()],
                [],
                $scenarioId,
                'blocked',
                [$code]
            ),
            'lineage' => RmOperationLineage::blocked($event, $classification),
            'finding' => [
                'code' => $code,
                'reference' => $event->fingerprint(),
            ],
        ];
    }

    /**
     * @param list<string> $inputs
     * @param array<string,string> $amounts
     * @param list<string> $warnings
     * @return array<string,mixed>
     */
    private static function determination(
        CanonicalEvent $event,
        array $inputs,
        array $amounts,
        string $scenarioId,
        string $status,
        array $warnings
    ): array {
        return TaxDetermination::fromArray([
            'schemaVersion' => '1.0.0',
            'determinationId' => 'determination.rm.'
                . substr(hash('sha256', $event->fingerprint()), 0, 32),
            'determinationType' => 'rm_foreign_capital_income',
            'inputFingerprints' => $inputs,
            'scenarioId' => $scenarioId,
            'ruleSetVersion' => RmPolicy::RULE_SET_VERSION,
            'amounts' => self::moneyMap($amounts),
            'status' => $status,
            'warnings' => $warnings,
        ])->toArray();
    }

    /** @return array{paymentDate:string,amount:string,currency:string} */
    private static function paymentFacts(CanonicalEvent $event): array
    {
        $data = $event->toArray();
        $money = $data['amount'] ?? null;
        $date = $data['paymentDate'] ?? null;
        if (!is_array($money) || !is_string($date)) {
            throw new \LogicException('Validated RM payment facts must exist.');
        }
        return [
            'paymentDate' => $date,
            'amount' => self::string($money, 'amount'),
            'currency' => self::string($money, 'currency'),
        ];
    }

    /**
     * @param array<string,string> $amounts
     * @return array<string,array{amount:string,currency:string}>
     */
    private static function moneyMap(array $amounts): array
    {
        $money = [];
        foreach ($amounts as $field => $amount) {
            $money[$field] = ['amount' => $amount, 'currency' => 'EUR'];
        }
        return $money;
    }

    /**
     * @param array<string,string> $amounts
     * @return array<string,array<string,string>>
     */
    private function rounded(array $amounts): array
    {
        $rounded = [];
        foreach ($amounts as $field => $amount) {
            $rounded[$field] = $this->rounding->round($amount, 2, 'half_up');
        }
        return $rounded;
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value)) {
            throw new \LogicException('Validated RM calculation field must be a string.');
        }
        return $value;
    }
}
