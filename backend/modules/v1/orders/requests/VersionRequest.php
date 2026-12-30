<?php

declare(strict_types=1);

namespace app\modules\v1\orders\requests;

use yii\base\Model;

/**
 * Confirming, shipping or cancelling an order (POST /api/v1/orders/{id}/confirm...): the version
 * of the order the client is acting on. An order changed since is a 409.
 */
final class VersionRequest extends Model
{
    public mixed $version = null;

    public function rules(): array
    {
        return [
            [['version'], 'required'],
            [['version'], 'integer'],
        ];
    }
}
