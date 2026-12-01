<?php declare(strict_types=1);
namespace Kingsoft\PersistRest;

use PHPUnit\Framework\TestCase;

class PageLinksTest extends TestCase
{
    private const BASE = 'http://localhost:8080';

    /** @return array<string,string> link name => href */
    private function links( int $offset, int $pageSize, bool $partial, ?string $query = null ): array
    {
        $links = PersistRest::pageLinks( self::BASE, 'Thing', $offset, $pageSize, $partial, $query );
        return array_column( $links, 'href', 'name' );
    }

    public function testFirstPageHasNoPrevLink(): void
    {
        $links = $this->links( 0, 10, true );

        $this->assertArrayNotHasKey( 'prev-page', $links );
        $this->assertSame( self::BASE . '/Thing[10,10]', $links['next-page'] );
    }

    public function testLastPageHasNoNextLink(): void
    {
        $links = $this->links( 20, 10, false );

        $this->assertArrayNotHasKey( 'next-page', $links );
        $this->assertSame( self::BASE . '/Thing[10,10]', $links['prev-page'] );
    }

    public function testMiddlePageHasBothLinks(): void
    {
        $links = $this->links( 10, 10, true );

        $this->assertSame( self::BASE . '/Thing[0,10]', $links['prev-page'] );
        $this->assertSame( self::BASE . '/Thing[20,10]', $links['next-page'] );
    }

    public function testPrevLinkDoesNotGoBelowZero(): void
    {
        $this->assertSame( self::BASE . '/Thing[0,10]', $this->links( 3, 10, true )['prev-page'] );
    }

    public function testRequestedPageSizeIsUsed(): void
    {
        $links = $this->links( 5, 5, true );

        $this->assertSame( self::BASE . '/Thing[0,5]', $links['prev-page'] );
        $this->assertSame( self::BASE . '/Thing[10,5]', $links['next-page'] );
    }

    public function testFilterOperatorsArePreserved(): void
    {
        $query = 'age=>5&name=!bob&city=Zur*';
        $links = $this->links( 0, 10, true, $query );

        $this->assertSame( self::BASE . "/Thing[10,10]?$query", $links['next-page'] );
    }

    public function testSingleLinkAlwaysPresent(): void
    {
        $this->assertSame( self::BASE . '/Thing/${id}', $this->links( 0, 10, false )['single'] );
    }
}
