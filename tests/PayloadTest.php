<?php declare(strict_types=1);
namespace Kingsoft\PersistRest;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PayloadTest extends TestCase
{
    public function testObjectIsDecoded(): void
    {
        $this->assertSame( [ 'name' => 'x', 'n' => 1 ], PersistRest::decodeJsonObject( '{"name":"x","n":1}' ) );
    }

    public function testEmptyObjectIsAccepted(): void
    {
        $this->assertSame( [], PersistRest::decodeJsonObject( '{}' ) );
    }

    public static function invalidBodies(): array
    {
        return [
            'no body'      => [ false ],
            'empty'        => [ '' ],
            'whitespace'   => [ "  \n" ],
            'not json'     => [ 'not json' ],
            'json null'    => [ 'null' ],
            'json number'  => [ '5' ],
            'json string'  => [ '"x"' ],
            'json list'    => [ '[1,2]' ],
            'truncated'    => [ '{"name":' ],
        ];
    }

    #[DataProvider( 'invalidBodies' )]
    public function testInvalidBodyThrowsInvalidArgument( string|false $body ): void
    {
        $this->expectException( \InvalidArgumentException::class );
        PersistRest::decodeJsonObject( $body );
    }
}
