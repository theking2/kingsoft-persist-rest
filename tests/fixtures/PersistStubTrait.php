<?php declare(strict_types=1);

namespace TestSpace;

/**
 * No-op storage methods so fixtures work without a database
 * (stands in for Kingsoft\Persist\Db\DBPersistTrait from kingsoft/persist-db)
 */
trait PersistStubTrait
{
    public function freeze(): bool { return true; }
    public function thaw( mixed $id ): ?\Kingsoft\Persist\IPersist { return null; }
    public function delete(): bool { return true; }
}
