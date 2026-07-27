<?php

declare(strict_types=1);

/**
 * Purpose: Orchestrates deterministic quantity, cash, position, and income reconciliation.
 * Boundaries:
 * - Uses canonical request data only and performs no storage, exchange-rate, or tax-form work.
 */

namespace DichiaroDaMe\Application\Service;

use DichiaroDaMe\Application\Dto\CanonicalWorkspaceRequest;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use DichiaroDaMe\Domain\Service\CashReconciler;
use DichiaroDaMe\Domain\Service\IncomeWithholdingReconciler;
use DichiaroDaMe\Domain\Service\QuantityReconciler;
use DichiaroDaMe\Domain\Type\OutcomeStatus;

final class ReconciliationService
{
    /** @var WorkspaceValidationService */
    private $validation;
    /** @var QuantityReconciler */
    private $quantities;
    /** @var CashReconciler */
    private $cash;
    /** @var IncomeWithholdingReconciler */
    private $income;

    public function __construct(
        WorkspaceValidationService $validation,
        QuantityReconciler $quantities,
        CashReconciler $cash,
        IncomeWithholdingReconciler $income
    ) {
        $this->validation = $validation;
        $this->quantities = $quantities;
        $this->cash = $cash;
        $this->income = $income;
    }

    /**
     * @return array{
     *   status:string,
     *   semanticHash:string,
     *   quantity:list<array<string,string|null>>,
     *   cash:list<array<string,string|null>>,
     *   incomeLinks:list<array{
     *     dividendFingerprint:string,
     *     withholdingFingerprints:list<string>,
     *     status:string
     *   }>,
     *   blockers:list<array<string,string>>,
     *   warnings:list<array<string,string>>
     * }
     */
    public function run(CanonicalWorkspaceRequest $request): array
    {
        $validation = $this->validation->validate($request);
        if ($validation['blockers'] !== []) {
            return [
                'status' => 'blocked',
                'semanticHash' => $validation['semanticHash'],
                'quantity' => [],
                'cash' => [],
                'incomeLinks' => [],
                'blockers' => $validation['blockers'],
                'warnings' => $validation['warnings'],
            ];
        }
        $quantity = $this->quantities->reconcile(
            $request->events(),
            $request->openingQuantities(),
            $request->closingQuantities(),
            $request->adjustments(),
            $request->quantityTolerance()
        );
        $cash = $this->cash->reconcile(
            $request->events(),
            $request->openingCash(),
            $request->closingCash(),
            $request->adjustments(),
            $request->cashTolerance()
        );
        $income = $this->income->reconcile($request->events());
        $warnings = array_merge(
            $validation['warnings'],
            $quantity['warnings'],
            $cash['warnings'],
            $income['warnings']
        );
        self::sortFindings($warnings);
        $result = [
            'status' => OutcomeStatus::fromFindings([], $warnings),
            'quantity' => $quantity['rows'],
            'cash' => $cash['rows'],
            'incomeLinks' => $income['links'],
            'blockers' => [],
            'warnings' => $warnings,
        ];
        $result['semanticHash'] = hash('sha256', CanonicalJson::encode($result));
        return $result;
    }

    /**
     * @param list<array<string,string>> $findings
     */
    private static function sortFindings(array &$findings): void
    {
        usort($findings, static function (array $left, array $right): int {
            return strcmp(
                $left['code'] . "\x1F" . $left['reference'],
                $right['code'] . "\x1F" . $right['reference']
            );
        });
    }
}
