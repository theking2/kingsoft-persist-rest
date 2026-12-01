<?php declare(strict_types=1);
namespace Kingsoft\PersistRest;

/**
 * Custom handler for one endpoint
 *
 * Extend this class and implement any of get(), post(), put(), patch(),
 * delete() and head(). Register it with PersistRequest:
 *
 *   new PersistRequest( [ 'Board' ], 'OPTIONS,GET,POST', '*', 0, [ 'Stats' => StatsHandler::class ] );
 *
 * - Only the methods the class implements are allowed for the endpoint
 *   (within the configured methods); others get 405 with an Allow header.
 * - OPTIONS is always handled by PersistRest (CORS preflight).
 * - The endpoint needs no persist class. If it has one, a method can fall
 *   back to the default behaviour with e.g. $this->api->get().
 * - A method must send the response itself, e.g. with Response::sendPayload().
 *   Exceptions are handled like in PersistRest: InvalidArgumentException
 *   gives 400, other exceptions 500.
 */
abstract class EndpointHandler
{
  /** Methods a handler can implement */
  public const METHODS = [ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD' ];

  public function __construct( protected readonly PersistRest $api )
  {
  }

  /**
   * The HTTP methods a handler class implements, upper case
   *
   * @param class-string<EndpointHandler> $class
   * @return string[]
   */
  public static function implementedMethods( string $class ): array
  {
    $methods = [];
    foreach( self::METHODS as $method ) {
      $name = strtolower( $method );
      if( method_exists( $class, $name ) && ( new \ReflectionMethod( $class, $name ) )->isPublic() ) {
        $methods[] = $method;
      }
    }
    return $methods;
  }
}
