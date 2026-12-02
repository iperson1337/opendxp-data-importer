<?php

/**
 * OpenDXP
 *
 * This source file is licensed under the GNU General Public License version 3 (GPLv3).
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) Pimcore GmbH (https://pimcore.com)
 * @copyright  Modification Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

namespace OpenDxp\Bundle\DataImporterBundle\Mapping\DataTarget;

use Exception;
use OpenDxp\Bundle\DataImporterBundle\Exception\InvalidConfigurationException;
use OpenDxp\Bundle\DataImporterBundle\Exception\InvalidInputException;
use OpenDxp\Bundle\DataImporterBundle\Mapping\Type\RelationWithMetadata;
use OpenDxp\Model\DataObject;
use OpenDxp\Model\DataObject\Data\ElementMetadata;
use OpenDxp\Model\DataObject\Data\ObjectMetadata;
use OpenDxp\Model\Element\DirtyIndicatorInterface;
use OpenDxp\Model\Element\Service;
use Override;

class ManyToManyRelation extends Direct
{
    const OVERWRITE_MODE_MERGE = 'merge';

    const OVERWRITE_MODE_REPLACE = 'replace';

    /**
     * @var bool
     */
    protected $overwriteMode;

    /** @var array<string, string> колонка advanced-поля => её тип (`number`, `text`, …) */
    private array $columnTypes = [];

    /**
     * @throws InvalidConfigurationException
     */
    #[Override]
    public function setSettings(array $settings): void
    {
        parent::setSettings($settings);
        $this->overwriteMode = $settings['overwriteMode'] ?? self::OVERWRITE_MODE_REPLACE;
    }

    /**
     * @param DataObject\Concrete|DataObject\Objectbrick\Data\AbstractData $valueContainer
     * @param string $fieldName
     * @param mixed $data
     *
     * @return void
     *
     * @throws InvalidConfigurationException
     */
    #[Override]
    protected function doAssignData($valueContainer, $fieldName, $data)
    {
        $fieldDefinition = $this->getFieldDefinition($valueContainer, $fieldName);

        switch ($fieldDefinition->getFieldtype()) {
            case 'manyToManyRelation':
            case 'manyToManyObjectRelation':
            case 'advancedManyToManyRelation':
            case 'advancedManyToManyObjectRelation':

                $setter = 'set' . ucfirst($fieldName);
                $getter = 'get' . ucfirst($fieldName);
                if ($this->hasRelationMetadata($data) && $fieldDefinition->getFieldtype() !== 'advancedManyToManyObjectRelation') {
                    throw new InvalidConfigurationException(sprintf('Relation metadata (loadDataObjectWithMetadata) needs an advancedManyToManyObjectRelation field, "%s" is %s.', $fieldName, $fieldDefinition->getFieldtype()));
                }
                $columnKeys = method_exists($fieldDefinition, 'getColumnKeys') ? $fieldDefinition->getColumnKeys() : [];
                $this->columnTypes = [];
                foreach (method_exists($fieldDefinition, 'getColumns') ? $fieldDefinition->getColumns() : [] as $column) {
                    $this->columnTypes[(string) ($column['key'] ?? '')] = (string) ($column['type'] ?? '');
                }
                $valueContainer->$setter(
                    $this->getMergedDataArray($valueContainer, $getter, $fieldDefinition->getFieldtype(), $data, $columnKeys),
                    $this->language
                );
                // isEqual() связей сравнивает только объекты: новое значение колонки у той же
                // связи без явной пометки не сохранится.
                if ($this->hasRelationMetadata($data) && $valueContainer instanceof DirtyIndicatorInterface) {
                    $valueContainer->markFieldDirty($fieldName, true);
                }

                break;

            default:
                throw new InvalidConfigurationException('Invalid field type for attribute ' . $fieldName .
                    '. Only supports advanced relation types, ' . $fieldDefinition->getFieldtype() . ' given.');
        }
    }

    /**
     * @param object $valueContainer
     * @param mixed $data
     * @param list<string> $columnKeys колонки метаданных advanced-поля
     *
     * @throws Exception
     */
    protected function getMergedDataArray($valueContainer, string $getter, string $fieldType, $data, array $columnKeys = []): array
    {
        if (null === $data) {
            return [];
        }

        $currentData = [];
        if ($this->overwriteMode == self::OVERWRITE_MODE_MERGE) {
            $hideUnpublished = DataObject::getHideUnpublished();
            DataObject::setHideUnpublished(false);
            $currentData = $valueContainer->$getter($this->language);
            DataObject::setHideUnpublished($hideUnpublished);
        }

        $newData = [];
        switch ($fieldType) {
            case 'manyToManyObjectRelation':
                if ($this->overwriteMode == self::OVERWRITE_MODE_MERGE) {
                    foreach ($currentData as $dataObject) {
                        $newData[$dataObject->getId()] = $dataObject;
                    }

                    foreach ($data as $dataObject) {
                        if (!isset($newData[$dataObject->getId()])) {
                            $newData[$dataObject->getId()] = $dataObject;
                        }
                    }
                } else {
                    return is_array($data) ? $data : [$data];
                }

                break;

            case 'advancedManyToManyObjectRelation':
                if ($this->overwriteMode == self::OVERWRITE_MODE_MERGE) {
                    foreach ($currentData as $metaDataObject) {
                        $newData[$metaDataObject->getObject()->getId()] = $metaDataObject;
                    }
                }
                if ($this->hasRelationMetadata($data)) {
                    return $this->mergeRelationMetadata($newData, $data, $fieldType, $columnKeys);
                }
                foreach ($data as $dataObject) {
                    if ($this->overwriteMode == self::OVERWRITE_MODE_REPLACE || !isset($newData[$dataObject->getId()])) {
                        $metaDataObject = new ObjectMetadata($this->fieldName, [], $dataObject);
                        $newData[$metaDataObject->getObject()->getId()] = $metaDataObject;
                    }
                }

                break;

            case 'manyToManyRelation':
                if ($this->overwriteMode == self::OVERWRITE_MODE_MERGE) {
                    foreach ($currentData as $element) {
                        $newData[Service::getElementType($element) . '_' . $element->getId()] = $element;
                    }
                    foreach ($data as $element) {
                        if (!isset($newData[Service::getElementType($element) . '_' . $element->getId()])) {
                            $newData[Service::getElementType($element) . '_' . $element->getId()] = $element;
                        }
                    }
                } else {
                    return is_array($data) ? $data : [$data];
                }

                break;

            case 'advancedManyToManyRelation':
                if ($this->overwriteMode == self::OVERWRITE_MODE_MERGE) {
                    foreach ($currentData as $metaDataElement) {
                        $newData[Service::getElementType($metaDataElement->getElement()) . '_' .
                        $metaDataElement->getElement()->getId()] = $metaDataElement;
                    }
                }
                foreach ($data as $element) {
                    if ($this->overwriteMode == self::OVERWRITE_MODE_REPLACE ||
                        !isset($newData[Service::getElementType($element) . '_' . $element->getId()])) {
                        $metaDataElement = new ElementMetadata($this->fieldName, [], $element);
                        $newData[Service::getElementType($metaDataElement->getElement()) . '_' . $element->getId()] =
                            $metaDataElement;
                    }
                }

                break;

        }

        return array_values($newData);
    }

    /**
     * @param mixed $data
     */
    private function hasRelationMetadata($data): bool
    {
        if (!is_array($data)) {
            return false;
        }
        foreach ($data as $item) {
            if ($item instanceof RelationWithMetadata) {
                return true;
            }
        }

        return false;
    }

    /**
     * Связи с метаданными (оператор `loadDataObjectWithMetadata`). Уже существующая связь
     * получает новые значения колонок — без этого импорт в режиме `merge` не мог обновить
     * метаданные. Связь, помеченная на снятие, убирается. Новая связь создаётся с колонками
     * поля, иначе метаданные не сохраняются.
     *
     * @param array<int|string, ObjectMetadata> $current связи поля по id объекта (пусто в режиме `replace`)
     * @param array<mixed> $data
     * @param list<string> $columnKeys
     *
     * @return list<ObjectMetadata>
     */
    private function mergeRelationMetadata(array $current, array $data, string $fieldType, array $columnKeys): array
    {
        foreach ($data as $item) {
            if (!$item instanceof RelationWithMetadata) {
                continue;
            }
            $id = $item->object->getId();
            if ($item->remove) {
                unset($current[$id]);
                continue;
            }
            $relation = $current[$id] ?? new ObjectMetadata($this->fieldName, $columnKeys, $item->object);
            $relation->setColumns($columnKeys);
            $metadata = $relation->getData();
            foreach ($item->metadata as $column => $value) {
                if (!in_array($column, $columnKeys, true)) {
                    throw new InvalidConfigurationException(sprintf('Column "%s" is not defined in relation field "%s" (%s).', $column, $this->fieldName, $fieldType));
                }
                $metadata[$column] = $this->columnValue($column, $value);
            }
            $relation->setData($metadata);
            $current[$id] = $relation;
        }

        return array_values($current);
    }

    /**
     * Значение колонки по её типу: в колонку `number` — только число (десятичная запятая
     * допускается и меняется на точку), иначе строка отклоняется. Остальные типы — как есть.
     *
     * @throws InvalidInputException
     */
    private function columnValue(string $column, mixed $value): mixed
    {
        if ($value === null || ($this->columnTypes[$column] ?? '') !== 'number') {
            return $value;
        }
        $number = str_replace([',', ' ', "\u{00A0}"], ['.', '', ''], trim((string) $value));
        if (!is_numeric($number)) {
            throw new InvalidInputException(sprintf('в колонке «%s» не число: «%s»', $column, (string) $value));
        }

        return $number;
    }
}
