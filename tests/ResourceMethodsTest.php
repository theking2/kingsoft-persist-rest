<?php declare(strict_types=1);
namespace Kingsoft\PersistRest;

use Kingsoft\Http\RequestMethod;
use PHPUnit\Framework\TestCase;

class ResourceMethodsTest extends TestCase
{
    private const GLOBAL = 'OPTIONS,HEAD,GET,POST,PUT,DELETE';

    public function testListFormUsesGlobalMethods(): void
    {
        $request = new PersistRequest( [ 'Board', 'BoardScore' ], self::GLOBAL );

        $this->assertSame( [ 'OPTIONS', 'HEAD', 'GET', 'POST', 'PUT', 'DELETE' ], $request->getResourceMethods( 'Board' ) );
        $this->assertTrue( $request->isMethodAllowedForResource( 'BoardScore', 'POST' ) );
    }

    public function testMapFormRestrictsMethodsPerResource(): void
    {
        $request = new PersistRequest( [
            'Board'      => 'GET',
            'BoardScore' => 'GET,POST',
            'LastScores' => 'GET',
        ], self::GLOBAL );

        $this->assertTrue( $request->isMethodAllowedForResource( 'LastScores', RequestMethod::Get ) );
        $this->assertFalse( $request->isMethodAllowedForResource( 'LastScores', RequestMethod::Post ) );
        $this->assertTrue( $request->isMethodAllowedForResource( 'BoardScore', RequestMethod::Post ) );
        $this->assertFalse( $request->isMethodAllowedForResource( 'BoardScore', RequestMethod::Delete ) );
    }

    public function testOptionsIsImplicitWhenGloballyAllowed(): void
    {
        $request = new PersistRequest( [ 'LastScores' => 'GET' ], self::GLOBAL );

        $this->assertSame( [ 'GET', 'OPTIONS' ], $request->getResourceMethods( 'LastScores' ) );
    }

    public function testOptionsNotAddedWhenNotGloballyAllowed(): void
    {
        $request = new PersistRequest( [ 'LastScores' => 'GET' ], 'GET,POST' );

        $this->assertSame( [ 'GET' ], $request->getResourceMethods( 'LastScores' ) );
    }

    public function testGlobalListIsUpperBound(): void
    {
        $request = new PersistRequest( [ 'Board' => 'GET,POST,DELETE' ], 'GET,POST,OPTIONS' );

        $this->assertSame( [ 'GET', 'POST', 'OPTIONS' ], $request->getResourceMethods( 'Board' ) );
        $this->assertFalse( $request->isMethodAllowedForResource( 'Board', 'DELETE' ) );
    }

    public function testMixedFormArrayValuesNullAndNormalization(): void
    {
        $request = new PersistRequest( [
            'Board',
            'BoardScore' => [ 'get', ' post ' ],
            'Other'      => null,
        ], 'GET, POST ,OPTIONS' );

        $this->assertSame( [ 'GET', 'POST', 'OPTIONS' ], $request->getResourceMethods( 'Board' ) );
        $this->assertSame( [ 'GET', 'POST', 'OPTIONS' ], $request->getResourceMethods( 'BoardScore' ) );
        $this->assertSame( [ 'GET', 'POST', 'OPTIONS' ], $request->getResourceMethods( 'Other' ) );
    }

    public function testGlobalMethodsAsArray(): void
    {
        $fromString = new PersistRequest( [ 'Board', 'LastScores' => 'GET' ], 'GET,POST,OPTIONS' );
        $fromArray  = new PersistRequest( [ 'Board', 'LastScores' => 'GET' ], [ 'get', ' POST ', 'Options' ] );

        $this->assertSame( [ 'GET', 'POST', 'OPTIONS' ], $fromArray->getAllowedMethods() );
        $this->assertSame( $fromString->getResourceMethods( 'Board' ), $fromArray->getResourceMethods( 'Board' ) );
        $this->assertSame( [ 'GET', 'OPTIONS' ], $fromArray->getResourceMethods( 'LastScores' ) );
    }

    public function testUnknownGlobalMethodInArrayThrows(): void
    {
        $this->expectException( \InvalidArgumentException::class );
        new PersistRequest( [ 'Board' ], [ 'GET', 'FETCH' ] );
    }

    public function testUnknownResourceHasNoMethods(): void
    {
        $request = new PersistRequest( [ 'Board' => 'GET' ], self::GLOBAL );

        $this->assertNull( $request->getResourceMethods( 'Nope' ) );
        $this->assertFalse( $request->isMethodAllowedForResource( 'Nope', 'GET' ) );
    }

    public function testUnknownMethodThrows(): void
    {
        $this->expectException( \InvalidArgumentException::class );
        new PersistRequest( [ 'Board' => 'GET,FETCH' ], self::GLOBAL );
    }

    public function testInvalidListEntryThrows(): void
    {
        $this->expectException( \InvalidArgumentException::class );
        new PersistRequest( [ 'Board', 42 ], self::GLOBAL );
    }
}
