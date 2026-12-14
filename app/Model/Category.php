<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * ActiveRecord model for product categories.
 *
 * @property int    $id
 * @property string $name
 * @property string|null $deleted_at
 */
class Category extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo / mysqli connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'categories');
    }

    /**
     * @return array<int,ActiveRecord>
     */
    public function search(string $term = ''): array
    {
        if ($term !== '') {
            $this->like('name', '%' . $term . '%');
        }

        return $this->isNull('deleted_at')->orderByColumn('name', 'ASC')->findAll();
    }
}
