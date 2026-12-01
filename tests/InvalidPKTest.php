<?php declare(strict_types=1);
namespace Kingsoft\PersistRest;

use Kingsoft\Http\{Request, RequestMethod};
use PHPUnit\Framework\TestCase;

/**
 * PersistRequest that resolves resources from the test fixtures namespace
 */
readonly class FixtureRequest extends PersistRequest
{
    protected function getNamespace(): string
    {
        return 'TestSpace';
    }
}

/**
 * Logger that keeps every record for assertions
 */
class RecordingLogger extends \Psr\Log\AbstractLogger
{
    public array $records = [];

    public function log( $level, string|\Stringable $message, array $context = [] ): void
    {
        $this->records[] = [ 'level' => $level, 'message' => (string) $message, 'context' => $context ];
    }

    public function hasRecord( string $level, string $message ): bool
    {
        foreach( $this->records as $record ) {
            if( $record['level'] === $level && $record['message'] === $message ) {
                return true;
            }
        }
        return false;
    }
}

/**
 * Calls isResourceValid() directly: going through handleRequest() would end
 * the PHPUnit process, because Response::sendMessage() exits on failure.
 */
class InvalidPKTest extends TestCase
{
    private function validate( string $resource, RecordingLogger $logger ): bool
    {
        $request = new FixtureRequest( [ $resource ], 'OPTIONS,HEAD,GET,POST,PUT,DELETE' );
        $request->setLogger( $logger );

        // method and resource are readonly and normally set by handleRequest()
        \Closure::bind( function () use ( $resource ) {
            $this->method   = RequestMethod::Get;
            $this->resource = $resource;
        }, $request, Request::class )();

        return ( new \ReflectionMethod( $request, 'isResourceValid' ) )->invoke( $request );
    }

    public function testResourceWithEmptyPrimaryKeyIsRejected(): void
    {
        $logger = new RecordingLogger();

        $this->assertFalse( $this->validate( 'InvalidPKResource', $logger ) );
        $this->assertTrue(
            $logger->hasRecord( 'error', 'Resource has invalid primary key' ),
            'Rejection should come from the primary key check, not from another failure'
        );
    }

    public function testResourceWithValidPrimaryKeyIsAccepted(): void
    {
        $logger = new RecordingLogger();

        $this->assertTrue( $this->validate( 'ValidPKResource', $logger ) );
        $this->assertFalse( $logger->hasRecord( 'error', 'Resource has invalid primary key' ) );
    }
}
