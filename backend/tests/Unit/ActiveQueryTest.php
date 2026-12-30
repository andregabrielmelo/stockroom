<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use tests\Support\App\TestFlag;
use tests\Support\App\TestTag;
use tests\Support\TestCase;
use yii\data\ActiveDataProvider;

/**
 * ActiveQuery's scopes: find() returns every row, notDeleted() and deleted() narrow it with the
 * model's conditions, qualified with the query's alias.
 */
final class ActiveQueryTest extends TestCase
{
    public function testFindReturnsEveryRowAndTheScopesNarrowIt(): void
    {
        [$kept, $deleted] = $this->flags('Ameixa', 'Amora');
        $ids = [$kept->id, $deleted->id];

        $this->assertSame($ids, $this->ids(TestFlag::find()->andWhere(['id' => $ids])));
        $this->assertSame([$kept->id], $this->ids(TestFlag::find()->notDeleted()->andWhere(['id' => $ids])));
        $this->assertSame([$deleted->id], $this->ids(TestFlag::find()->deleted()->andWhere(['id' => $ids])));
    }

    public function testTheConditionUsesTheAliasSetBeforeTheScope(): void
    {
        [$kept, $deleted] = $this->flags('Damasco', 'Durião');
        $query = TestFlag::find()->alias('f')->notDeleted()->andWhere(['f.id' => [$kept->id, $deleted->id]]);

        $this->assertSame([$kept->id], $this->ids($query, 'f.id'));
        $this->assertStringContainsString('"f"."is_deleted"', $query->createCommand()->getRawSql());
    }

    public function testAModelWithoutConditionsHasNoDeletedRows(): void
    {
        $tag = new TestTag(['label' => 'fruta']);
        $tag->save();

        $this->assertSame([$tag->id], $this->ids(TestTag::find()->notDeleted()->andWhere(['id' => $tag->id])));
        $this->assertSame([], $this->ids(TestTag::find()->deleted()->andWhere(['id' => $tag->id])));
    }

    public function testADataProviderCountsWhatItLists(): void
    {
        [$kept, $deleted] = $this->flags('Jabuticaba', 'Jambo');
        $provider = new ActiveDataProvider(['query' => TestFlag::find()->notDeleted()->andWhere(['id' => [$kept->id, $deleted->id]])]);

        $this->assertSame(1, $provider->getTotalCount());
        $this->assertCount(1, $provider->getModels());
    }

    /**
     * A kept flag and a deleted one.
     *
     * @return array{TestFlag, TestFlag}
     */
    private function flags(string $kept, string $deleted): array
    {
        // Set the flag: a new record doesn't load the column's default, and null isn't false.
        $first = new TestFlag(['name' => $kept, 'is_deleted' => false]);
        $this->assertTrue($first->save());
        $second = new TestFlag(['name' => $deleted, 'is_deleted' => true]);
        $this->assertTrue($second->save());

        return [$first, $second];
    }

    /**
     * @param ActiveQuery<covariant ActiveRecord> $query
     *
     * @return list<int>
     */
    private function ids(ActiveQuery $query, string $column = 'id'): array
    {
        return array_values(array_map(intval(...), (clone $query)->select($column)->orderBy($column)->column()));
    }
}
