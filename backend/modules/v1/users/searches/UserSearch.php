<?php

declare(strict_types=1);

namespace app\modules\v1\users\searches;

use app\core\exceptions\ValidationException;
use app\domain\users\Role;
use app\domain\users\User;
use app\domain\users\UserStatus;
use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\Query;

/**
 * The users list, of the current workspace only (guests' users are in their own), without deleted
 * users: `q` searches name and email (ignoring case); filters `status`, and `role` (users who have
 * that role, among others).
 */
final class UserSearch extends Model
{
    public mixed $q = null;
    /** A status's value from the query string; the rules check it. */
    public mixed $status = null;
    /** A role's value from the query string; the rules check it. */
    public mixed $role = null;

    public function rules(): array
    {
        return [
            [['q'], 'trim'],
            [['q'], 'string', 'max' => 200],
            [['status'], 'in', 'range' => UserStatus::values()],
            [['role'], 'in', 'range' => Role::values()],
        ];
    }

    /**
     * @param array<array-key, mixed> $params the request's query parameters
     *
     * @throws ValidationException
     */
    public function search(array $params): ActiveDataProvider
    {
        $this->load($params, '');
        if (!$this->validate()) {
            throw new ValidationException($this->errors);
        }

        $users = User::tableName();
        $query = User::find()->notDeleted();
        $query->andWhere(["$users.workspace_id" => Yii::$app->workspace->requireId()]);
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['or', ['ilike', "$users.name", $this->q], ['ilike', "$users.email", $this->q]]);
        }
        $query->andFilterWhere(["$users.status" => $this->status]);
        if (is_string($this->role) && $this->role !== '') {
            // auth_assignment.user_id is text (Yii's schema).
            $query->andWhere(['in', "CAST($users.id AS varchar)", new Query()
                ->select('user_id')
                ->from('{{%auth_assignment}}')
                ->where(['item_name' => $this->role])]);
        }

        return new ActiveDataProvider(['query' => $query]);
    }
}
