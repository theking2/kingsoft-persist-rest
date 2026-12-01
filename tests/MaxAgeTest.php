<?php declare(strict_types=1);
namespace Kingsoft\PersistRest;

use PHPUnit\Framework\TestCase;

class MaxAgeTest extends TestCase
{
    private function request(): PersistRequest
    {
        return new PersistRequest( [ 'Board' ], 'OPTIONS,GET' );
    }

    public function testDefaultMaxAge(): void
    {
        $this->assertSame( 86400, ( new PersistRest( $this->request() ) )->getMaxAge() );
    }

    public function testCustomMaxAge(): void
    {
        $this->assertSame( 600, ( new PersistRest( $this->request(), new \Psr\Log\NullLogger, 600 ) )->getMaxAge() );
    }

    public function testNullMaxAgeOmitsHeader(): void
    {
        $this->assertNull( ( new PersistRest( $this->request(), new \Psr\Log\NullLogger, null ) )->getMaxAge() );
    }
}
