<?php declare(strict_types=1);
namespace Kingsoft\PersistRest;

use Kingsoft\Http\{Request, RequestMethod, Response, StatusCode};

readonly class PersistRequest extends Request
{
  public \ReflectionClass $resourceClass;
  /**
   * Handle a GET request, if {id} is provided attempt to retrieve one, otherwise all.
   *
   * @return void
   * @throws \Exception, \InvalidArgumentException, \Kingsoft\DB\DatabaseException, \Kingsoft\Persist\RecordNotFoundException
   */
  protected function getNamespace(): string
  {
    return SETTINGS[ 'api' ][ 'namespace' ];
  }

  /**
   * Allowed methods per resource, already intersected with the global list.
   * @var array<string, string[]>
   */
  protected array $resourceMethods;

  /**
   * Custom endpoint handlers, resource name => EndpointHandler class
   * @var array<string, class-string<EndpointHandler>>
   */
  protected array $handlers;

  /**
   * @param array $allowedEndpoints Either a list of resource names (all use the global methods)
   *   or a map of resource name => methods, e.g. [ 'Board' => 'GET', 'BoardScore' => 'GET,POST' ].
   *   Methods may be a comma separated string or an array; null falls back to the global list.
   *   Both forms can be mixed. OPTIONS is always added when it is allowed globally (CORS preflight).
   * @param string|string[] $allowedMethods Global methods, comma separated or an array
   *   (e.g. 'GET,POST' or [ 'GET', 'POST' ]), the upper bound for every resource
   * @param string $allowedOrigin Allowed origin
   * @param int $skipParts Number of path parts to skip
   * @param array<string, class-string<EndpointHandler>> $handlers Custom handlers, resource name => class.
   *   A handler endpoint does not need to be listed in $allowedEndpoints (it then uses the global methods)
   *   and needs no persist class. Its methods are limited to those the handler implements, plus OPTIONS.
   * @throws \InvalidArgumentException on a malformed endpoint entry, an unknown method name or an invalid handler
   */
  public function __construct(
    array $allowedEndpoints,
    string|array $allowedMethods = 'GET,POST,PUT,DELETE,PATCH,OPTIONS',
    string $allowedOrigin = '*',
    int $skipParts = 0,
    array $handlers = []
  ) {
    $globalMethods   = self::parseMethodList( $allowedMethods );
    $endpoints       = [];
    $resourceMethods = [];
    foreach( $allowedEndpoints as $key => $value ) {
      if( is_int( $key ) ) {
        // list form: 'Resource'
        if( !is_string( $value ) || $value === '' ) {
          throw new \InvalidArgumentException( "Invalid endpoint entry at index $key, expected a resource name" );
        }
        $endpoints[]               = $value;
        $resourceMethods[ $value ] = $globalMethods;
        continue;
      }
      // map form: 'Resource' => 'GET,POST'
      $methods = $value === null
        ? $globalMethods
        : array_values( array_intersect( self::parseMethodList( $value ), $globalMethods ) );
      if( in_array( RequestMethod::Options->value, $globalMethods, true )
        && !in_array( RequestMethod::Options->value, $methods, true ) ) {
        $methods[] = RequestMethod::Options->value;
      }
      $endpoints[]             = $key;
      $resourceMethods[ $key ] = $methods;
    }

    // custom handlers: limit the methods to the ones the handler implements
    foreach( $handlers as $resource => $class ) {
      if( !is_string( $resource ) || $resource === '' ) {
        throw new \InvalidArgumentException( "Invalid handler entry, expected resource name => handler class" );
      }
      if( !is_string( $class ) || !is_subclass_of( $class, EndpointHandler::class ) ) {
        throw new \InvalidArgumentException( "Handler for '$resource' must be a subclass of " . EndpointHandler::class );
      }
      if( !in_array( $resource, $endpoints, true ) ) {
        $endpoints[]                  = $resource;
        $resourceMethods[ $resource ] = $globalMethods;
      }
      $implemented = EndpointHandler::implementedMethods( $class );
      $resourceMethods[ $resource ] = array_values( array_filter(
        $resourceMethods[ $resource ],
        fn( $method ) => $method === RequestMethod::Options->value || in_array( $method, $implemented, true )
      ) );
    }
    $this->handlers        = $handlers;
    $this->resourceMethods = $resourceMethods;

    parent::__construct(
      $endpoints,
      implode( ',', $globalMethods ),
      $allowedOrigin,
      $skipParts
    );
  }

  /**
   * Normalize a method list (comma separated string or array) to unique upper case method names
   * @return string[]
   * @throws \InvalidArgumentException on an unknown method
   */
  private static function parseMethodList( string|array $methods ): array
  {
    if( is_string( $methods ) ) {
      $methods = explode( ',', $methods );
    }
    $result = [];
    foreach( $methods as $method ) {
      $method = strtoupper( trim( (string) $method ) );
      if( $method === '' ) {
        continue;
      }
      if( RequestMethod::tryFrom( $method ) === null ) {
        throw new \InvalidArgumentException( "Unknown HTTP method '$method'" );
      }
      $result[ $method ] = $method;
    }
    return array_values( $result );
  }

  /**
   * The methods allowed for a resource, or null if the resource is not an allowed endpoint
   * @return string[]|null
   */
  public function getResourceMethods( string $resource ): ?array
  {
    return $this->resourceMethods[ $resource ] ?? null;
  }

  /**
   * The custom handler class for a resource, or null if it uses the default handling
   * @return class-string<EndpointHandler>|null
   */
  public function getHandlerClass( string $resource ): ?string
  {
    return $this->handlers[ $resource ] ?? null;
  }

  /**
   * Check if a method is allowed for a resource
   */
  public function isMethodAllowedForResource( string $resource, string|RequestMethod $method ): bool
  {
    $method = $method instanceof RequestMethod ? $method->value : strtoupper( $method );
    return in_array( $method, $this->resourceMethods[ $resource ] ?? [], true );
  }

  /**
   * Send 405 with an Allow header for the current resource and stop
   */
  protected function sendMethodNotAllowed( array $methods ): never
  {
    $this->logger->notice(
      'Method not allowed for resource',
      [ 'resource' => $this->resource, 'method' => $this->method->value, 'allowed' => $methods ]
    );
    header( 'Allow: ' . implode( ', ', $methods ) );
    Response::sendStatusCode( StatusCode::MethodNotAllowed );
    Response::sendMessage(
      StatusCode::toString( StatusCode::MethodNotAllowed ),
      StatusCode::MethodNotAllowed,
      "Method {$this->method->value} not allowed for resource '{$this->resource}'"
    );
    exit;
  }

  protected function isResourceValid(): bool
  {
    if( !parent::isResourceValid() ) {
      return false;
    }
    // per resource methods, checked before the resource class is instantiated
    $methods = $this->getResourceMethods( $this->resource ) ?? [];
    header( 'Access-Control-Allow-Methods: ' . implode( ',', $methods ) );
    if( !$this->isMethodAllowedForResource( $this->resource, $this->method ) ) {
      $this->sendMethodNotAllowed( $methods );
    }
    $fullyQualifiedResourceClass = '\\' . $this->getNamespace() . '\\' . $this->resource;
    // a handler endpoint needs no persist class
    if( $this->getHandlerClass( $this->resource ) !== null && !class_exists( $fullyQualifiedResourceClass ) ) {
      $this->logger->debug( 'Handler endpoint without persist class', [ 'resource' => $this->resource ] );
      return true;
    }
    // test the resource
    try {
      $this->resourceClass         = new \ReflectionClass(
        $fullyQualifiedResourceClass
      );
      // Validate the primary key before instantiating: Base::__construct()
      // uses it as a property name and fails with an unrelated error when empty
      if( $this->resourceClass->hasMethod( 'getPrimaryKey' ) ) {
        $primaryKey = $this->resourceClass->getMethod( 'getPrimaryKey' )->invoke( null );
        if( empty( $primaryKey ) || !is_string( $primaryKey ) || trim( $primaryKey ) === '' ) {
          $this->logger->error( 
            'Resource has invalid primary key', 
            [ 'resource' => $fullyQualifiedResourceClass, 'primaryKey' => $primaryKey ] 
          );
          throw new \InvalidArgumentException( 
            "Resource '{$this->resource}' does not have a valid primary key. " .
            "Primary key cannot be empty. Please check the table structure and regenerate the resource class." 
          );
        }
      }

      $resourceInstance = $this->resourceClass->newInstance();
      unset( $resourceInstance );
      $this->logger->debug( 'Instantiated resourceObject successful', [ 'resource' => $fullyQualifiedResourceClass ] );

      return true;

    } catch ( \Exception $e ) {
      $this->logger->info( 'Instantiate resourceObject failure', [ 'resource' => $fullyQualifiedResourceClass, 'error' => $e->getMessage() ] );

      return false;
    }
  }
  public function newResource( mixed ...$args ): object
  {
    return $this->resourceClass->newInstance( $args[0] );
  }
  public function getResourceMethod( string $name ): \ReflectionMethod
  {
    return $this->resourceClass->getMethod( $name );
  }
  public function getResourceClass(): \ReflectionClass
  {
    return $this->resourceClass;
  }
}
