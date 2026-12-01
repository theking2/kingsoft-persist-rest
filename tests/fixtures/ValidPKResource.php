<?php declare(strict_types=1);

namespace TestSpace;

/**
 * Test resource with a valid primary key
 */
final class ValidPKResource extends \Kingsoft\Persist\Base
{
    use PersistStubTrait;

    protected ?int $id;
    protected ?string $name;

    public static function getPrimaryKey(): string { return 'id'; }
    public static function isPrimaryKeyAutoIncrement(): bool { return true; }
    public static function getTableName(): string { return '`test_table`'; }
    public static function getFields(): array {
        return [
            'id'   => ['int', 0],
            'name' => ['string', 255],
        ];
    }
}
