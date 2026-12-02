<?php

/**
 * OpenDXP
 *
 * This source file is licensed under the GNU General Public License version 3 (GPLv3).
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

namespace OpenDxp\Bundle\DataImporterBundle\Mapping\Operator\Simple;

use OpenDxp\Bundle\DataImporterBundle\Exception\InvalidConfigurationException;
use OpenDxp\Bundle\DataImporterBundle\Exception\InvalidInputException;
use OpenDxp\Bundle\DataImporterBundle\Mapping\Type\RelationWithMetadata;
use OpenDxp\Bundle\DataImporterBundle\Mapping\Type\TransformationDataTypeService;
use OpenDxp\Model\DataObject\Concrete;
use Override;

/**
 * Связь с метаданными из одной строки файла: колонки источника — `[ключ объекта, значение
 * колонки 1, значение колонки 2, …]`. Объект грузится так же, как в {@see LoadDataObject}
 * (по id, пути или атрибуту), значения ложатся в колонки `metadataColumns` по порядку.
 *
 * Результат — список из одного {@see RelationWithMetadata} для data target `manyToManyRelation`
 * и поля `advancedManyToManyObjectRelation`. Пустой ключ и ключ, по которому объект не найден,
 * отклоняют строку ({@see InvalidInputException}).
 * Пустая строка в значении колонки — `null`. Если все колонки пусты, а `removeIfMetadataEmpty`
 * включён, связь помечается на снятие: в режиме `merge` она убирается из поля.
 */
class LoadDataObjectWithMetadata extends LoadDataObject
{
    /** @var list<string> */
    protected array $metadataColumns = [];

    protected bool $removeIfMetadataEmpty = false;

    #[Override]
    public function setSettings(array $settings): void
    {
        parent::setSettings($settings);

        $columns = $settings['metadataColumns'] ?? [];
        if (is_string($columns)) {
            $columns = explode(',', $columns);
        }
        $this->metadataColumns = array_values(array_filter(
            array_map(static fn ($column): string => trim((string) $column), (array) $columns),
            static fn (string $column): bool => $column !== '',
        ));
        if ($this->metadataColumns === []) {
            throw new InvalidConfigurationException('Load data object with metadata: list the metadata columns.');
        }
        $this->removeIfMetadataEmpty = (bool) ($settings['removeIfMetadataEmpty'] ?? false);
    }

    /**
     * @param mixed $inputData
     *
     * @return list<RelationWithMetadata>
     */
    #[Override]
    public function process($inputData, bool $dryRun = false)
    {
        $values = is_array($inputData) ? array_values($inputData) : [$inputData];
        $key = $values[0] ?? null;
        if (!$dryRun && (!is_scalar($key) || trim((string) $key) === '')) {
            throw new InvalidInputException('не указан объект для связи');
        }
        $object = parent::process($key, $dryRun);
        if (!$object instanceof Concrete) {
            // Ключ есть, а объекта нет — строку отклоняем: иначе она «импортирована успешно»,
            // ничего не записав, и пользователь не увидит её среди отклонённых.
            if (!$dryRun && is_scalar($key) && trim((string) $key) !== '') {
                throw new InvalidInputException(sprintf('объект «%s» для связи не найден', trim((string) $key)));
            }

            return [];
        }

        $metadata = [];
        foreach ($this->metadataColumns as $position => $column) {
            $value = $values[$position + 1] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $metadata[$column] = ($value === '' ? null : $value);
        }
        $empty = array_filter($metadata, static fn ($value): bool => $value !== null) === [];

        return [new RelationWithMetadata($object, $metadata, $this->removeIfMetadataEmpty && $empty)];
    }

    /**
     * @throws InvalidConfigurationException
     */
    #[Override]
    public function evaluateReturnType(string $inputType, ?int $index = null): string
    {
        if (in_array($inputType, [TransformationDataTypeService::DEFAULT_TYPE, TransformationDataTypeService::DEFAULT_ARRAY], true)) {
            return TransformationDataTypeService::ADVANCED_DATA_OBJECT_ARRAY;
        }

        throw new InvalidConfigurationException(sprintf("Unsupported input type '%s' for load data object with metadata operator at transformation position %s", $inputType, $index));
    }

    /**
     * @param mixed $inputData
     *
     * @return mixed
     */
    #[Override]
    public function generateResultPreview($inputData)
    {
        if (!is_array($inputData)) {
            return parent::generateResultPreview($inputData);
        }

        $preview = [];
        foreach ($inputData as $item) {
            if (!$item instanceof RelationWithMetadata) {
                $preview[] = parent::generateResultPreview($item);
                continue;
            }
            $columns = [];
            foreach ($item->metadata as $column => $value) {
                $columns[] = $column . '=' . ($value === null ? '∅' : (string) $value);
            }
            $preview[] = sprintf(
                'DataObject: %s (ID: %d) [%s]%s',
                $item->object->getFullPath(),
                $item->object->getId(),
                implode(', ', $columns),
                $item->remove ? ' — remove' : '',
            );
        }

        return $preview;
    }
}
