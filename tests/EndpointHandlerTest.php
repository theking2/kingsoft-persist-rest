<?php declare(strict_types=1);
namespace Kingsoft\PersistRest;

use PHPUnit\Framework\TestCase;
use TestSpace\StatsHandler;

class EndpointHandlerTest extends TestCase
{
    public function testImplementedMethodsOnlyCountsPublicMethods(): void
    {
        $this->assertSame( [ 'GET', 'POST' ], EndpointHandler::implementedMethods( StatsHandler::class ) );
    }

    public function testHandlerEndpointIsAddedWithImplementedMethods(): void
    {
        $request = new PersistRequest( [ 'Board' ], 'OPTIONS,GET,POST,PUT,DELETE', '*', 0, [ 'Stats' => StatsHandler::class ] );

        $this->assertSame( [ 'OPTIONS', 'GET', 'POST' ], $request->getResourceMethods( 'Stats' ) );
        $this->assertSame( StatsHandler::class, $request->getHandlerClass( 'Stats' ) );
        $this->assertNull( $request->getHandlerClass( 'Board' ) );
        $this->assertSame( [ 'OPTIONS', 'GET', 'POST', 'PUT', 'DELETE' ], $request->getResourceMethods( 'Board' ) );
    }

    public function testConfiguredMethodsStillLimitHandlerEndpoint(): void
    {
        $request = new PersistRequest( [ 'Stats' => 'GET' ], 'OPTIONS,GET,POST', '*', 0, [ 'Stats' => StatsHandler::class ] );

        $this->assertSame( [ 'GET', 'OPTIONS' ], $request->getResourceMethods( 'Stats' ) );
        $this->assertFalse( $request->isMethodAllowedForResource( 'Stats', 'POST' ) );
    }

    public function testOptionsNotAddedWhenNotGloballyAllowed(): void
    {
        $request = new PersistRequest( [], 'GET,POST', '*', 0, [ 'Stats' => StatsHandler::class ] );

        $this->assertSame( [ 'GET', 'POST' ], $request->getResourceMethods( 'Stats' ) );
    }

    public function testHandlerMustExtendEndpointHandler(): void
    {
        $this->expectException( \InvalidArgumentException::class );
        new PersistRequest( [], 'GET', '*', 0, [ 'Stats' => \stdClass::class ] );
    }

    public function testHandlerKeyMustBeResourceName(): void
    {
        $this->expectException( \InvalidArgumentException::class );
        new PersistRequest( [], 'GET', '*', 0, [ StatsHandler::class ] );
    }
}
