<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * ActiveRecord model for products.
 *
 * @property int         $id
 * @property string      $name
 * @property string      $description
 * @property int|float   $price
 * @property int         $stock
 * @property int         $category_id
 */
class Product extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo / mysqli connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'products');
    }
}
