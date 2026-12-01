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

namespace OpenDxp\Bundle\DataImporterBundle\Mapping\Type;

use OpenDxp\Model\DataObject\Concrete;

/**
 * Связь с объектом и значениями её колонок-метаданных — результат оператора
 * `loadDataObjectWithMetadata` для data target `manyToManyRelation` и поля
 * `advancedManyToManyObjectRelation`.
 *
 * `remove` — строка просит снять связь с объектом (все колонки пусты и оператор настроен
 * снимать такие связи).
 */
final class RelationWithMetadata
{
    /**
     * @param array<string, mixed> $metadata колонка => значение
     */
    public function __construct(
        public readonly Concrete $object,
        public readonly array $metadata,
        public readonly bool $remove = false,
    ) {
    }
}
