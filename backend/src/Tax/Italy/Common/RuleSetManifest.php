<?php

declare(strict_types=1);

/**
 * Purpose: Validates and fingerprints one explicitly year-bound rule-set manifest.
 * Boundaries:
 * - Contains metadata and algorithms descriptions, not HTTP, DB, filesystem, or form rows.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use JsonSerializable;

final class RuleSetManifest implements JsonSerializable
{
    /** @var array<string,mixed> */
    private $data;
    /** @var string */
    private $version;
    /** @var string */
    private $taxYear;
    /** @var string */
    private $formYear;
    /** @var string */
    private $status;
    /** @var array{name:string,maximumPreviousDays:string} */
    private $fallbackPolicy;

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'fallbackPolicy',
            'formModel',
            'formYear',
            'releasedAt',
            'rules',
            'schemaVersion',
            'sourceCatalog',
            'status',
            'taxYear',
            'version',
        ]);
        RecordFields::schemaVersion($data);
        self::year($data, 'taxYear');
        self::year($data, 'formYear');
        RecordFields::identifier(
            RecordFields::string($data, 'formModel'),
            'formModel'
        );
        RecordFields::identifier(
            RecordFields::string($data, 'version'),
            'ruleSetVersion'
        );
        $status = RecordFields::string($data, 'status');
        RuleReleaseStatus::assert($status);
        $releasedAt = RecordFields::nullableString($data, 'releasedAt');
        if ($status === RuleReleaseStatus::RELEASED && $releasedAt === null) {
            throw new InvalidDomainValue('releasedAt', 'required for released rule set');
        }
        if ($releasedAt !== null) {
            RecordFields::timestamp($releasedAt, 'releasedAt');
        }
        $fallback = self::fallback($data['fallbackPolicy']);
        $sourceIds = self::sources($data['sourceCatalog']);
        self::rules($data['rules'], $sourceIds);
        $manifest = new self();
        $manifest->data = $data;
        $manifest->version = RecordFields::string($data, 'version');
        $manifest->taxYear = RecordFields::string($data, 'taxYear');
        $manifest->formYear = RecordFields::string($data, 'formYear');
        $manifest->status = $status;
        $manifest->fallbackPolicy = $fallback;
        return $manifest;
    }

    public function version(): string
    {
        return $this->version;
    }

    public function taxYear(): string
    {
        return $this->taxYear;
    }

    public function formYear(): string
    {
        return $this->formYear;
    }

    public function status(): string
    {
        return $this->status;
    }

    /** @return array{name:string,maximumPreviousDays:string} */
    public function fallbackPolicy(): array
    {
        return $this->fallbackPolicy;
    }

    public function semanticHash(): string
    {
        return hash('sha256', CanonicalJson::encode($this->data));
    }

    /** @return array<string,mixed> */
    public function jsonSerialize(): array
    {
        return $this->data + ['manifestSha256' => $this->semanticHash()];
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function year(array $data, string $field): void
    {
        if (preg_match('/^\d{4}$/D', RecordFields::string($data, $field)) !== 1) {
            throw new InvalidDomainValue($field, 'four-digit explicit year');
        }
    }

    /**
     * @param mixed $rules
     * @param list<string> $knownSourceIds
     */
    private static function rules($rules, array $knownSourceIds): void
    {
        if (!is_array($rules) || array_values($rules) !== $rules || $rules === []) {
            throw new InvalidDomainValue('rules', 'non-empty rule list');
        }
        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                throw new InvalidDomainValue('rules', 'rule object list');
            }
            RecordFields::exact($rule, ['algorithm', 'id', 'sourceIds', 'test']);
            RecordFields::identifier(RecordFields::string($rule, 'id'), 'ruleId');
            RecordFields::string($rule, 'algorithm');
            $sourceIds = RecordFields::stringList($rule['sourceIds'], 'sourceIds');
            if ($sourceIds === [] || array_diff($sourceIds, $knownSourceIds) !== []) {
                throw new InvalidDomainValue('sourceIds', 'known non-empty source list');
            }
            RecordFields::string($rule, 'test');
        }
    }

    /**
     * @param mixed $sources
     * @return list<string>
     */
    private static function sources($sources): array
    {
        if (!is_array($sources) || array_values($sources) !== $sources || $sources === []) {
            throw new InvalidDomainValue('sourceCatalog', 'non-empty source list');
        }
        $ids = [];
        foreach ($sources as $source) {
            if (!is_array($source)) {
                throw new InvalidDomainValue('sourceCatalog', 'source object list');
            }
            RecordFields::exact($source, ['document', 'id', 'pageOrSection', 'url']);
            $id = RecordFields::identifier(
                RecordFields::string($source, 'id'),
                'sourceId'
            );
            if (in_array($id, $ids, true)) {
                throw new InvalidDomainValue('sourceId', 'unique source identifier');
            }
            $ids[] = $id;
            RecordFields::string($source, 'document');
            RecordFields::string($source, 'pageOrSection');
            $url = RecordFields::string($source, 'url');
            $host = parse_url($url, PHP_URL_HOST);
            if (
                preg_match('#^https://#D', $url) !== 1
                || !is_string($host)
                || !self::officialHost($host)
            ) {
                throw new InvalidDomainValue(
                    'sourceUrl',
                    'allowlisted official HTTPS URL'
                );
            }
        }
        return $ids;
    }

    /**
     * @param mixed $policy
     * @return array{name:string,maximumPreviousDays:string}
     */
    private static function fallback($policy): array
    {
        if (!is_array($policy)) {
            throw new InvalidDomainValue('fallbackPolicy', 'explicit policy object');
        }
        RecordFields::exact($policy, ['maximumPreviousDays', 'name']);
        $name = RecordFields::identifier(
            RecordFields::string($policy, 'name'),
            'fallbackPolicy'
        );
        $days = RecordFields::string($policy, 'maximumPreviousDays');
        if (preg_match('/^(?:[1-9]|[12]\d|3[01])$/D', $days) !== 1) {
            throw new InvalidDomainValue(
                'maximumPreviousDays',
                'integer string between one and 31'
            );
        }
        return ['name' => $name, 'maximumPreviousDays' => $days];
    }

    private static function officialHost(string $host): bool
    {
        $authorities = [
            'bancaditalia.it',
            'agenziaentrate.gov.it',
            'normattiva.it',
        ];
        foreach ($authorities as $authority) {
            if (
                $host === $authority
                || substr($host, -strlen('.' . $authority)) === '.' . $authority
            ) {
                return true;
            }
        }
        return false;
    }

    private function __construct()
    {
        $this->data = [];
        $this->version = '';
        $this->taxYear = '';
        $this->formYear = '';
        $this->status = '';
        $this->fallbackPolicy = ['name' => '', 'maximumPreviousDays' => ''];
    }
}
