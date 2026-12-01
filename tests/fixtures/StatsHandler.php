<?php declare(strict_types=1);

namespace TestSpace;

/**
 * Handler implementing GET and POST only
 */
final class StatsHandler extends \Kingsoft\PersistRest\EndpointHandler
{
    public function get(): void {}
    public function post(): void {}
    protected function delete(): void {} // not public: not an HTTP method
}
