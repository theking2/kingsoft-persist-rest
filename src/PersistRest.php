<?php declare(strict_types=1);
namespace Kingsoft\PersistRest;

use Kingsoft\Http\{Response, StatusCode, ContentType, Rest};
use Kingsoft\Persist\Base as PersistBase;
use Kingsoft\PersistRest\PersistRequest;

/**
 * Implementation of the Rest abstract class backed by a PersistDb Class
 *
 * @return void
 * @throws \Exception, \InvalidArgumentException, \Kingsoft\DB\DatabaseException, \Kingsoft\Persist\RecordNotFoundException
 */
readonly class PersistRest extends Rest
{
  /**
   * @param PersistRequest $request
   * @param \Psr\Log\LoggerInterface $logger
   * @param ?int $controlMaxAge preflight cache time in seconds, null to omit Access-Control-Max-Age
   * @param bool $hateoasLinks include the HATEOAS links (single, prev-page, next-page) in list responses
   */
  public function __construct(
    PersistRequest $request,
    \Psr\Log\LoggerInterface $logger = new \Psr\Log\NullLogger,
    ?int $controlMaxAge = 86400,
    protected bool $hateoasLinks = true
  ) {
    parent::__construct( $request, $logger, $controlMaxAge );
  }

  // #MARK: Dispatch
  /**
   * Handle the request: a custom EndpointHandler registered for the resource
   * gets every method except OPTIONS, other resources use the methods below.
   */
  public function handleRequest(): void
  {
    try {
      if( $this->request->handleRequest() ) {
        $method  = strtolower( $this->request->method->value );
        $handler = $method === 'options' ? null : $this->request->getHandlerClass( $this->request->resource );
        if( $handler !== null ) {
          $this->logger->debug( 'Custom handler', [ 'resource' => $this->request->resource, 'handler' => $handler, 'method' => $method ] );
          ( new $handler( $this ) )->{$method}();
          return;
        }
        $this->{$method}();
      }

    } catch ( \InvalidArgumentException $e ) {
      Response::sendStatusCode( StatusCode::BadRequest );
      Response::sendContentType( ContentType::Json );
      exit( $this->createExceptionBody( $e ) );

    } catch ( \Throwable $e ) {
      // \Throwable also catches PHP errors (TypeError, ...) so they never reach the client as a fatal error page
      Response::sendStatusCode( StatusCode::InternalServerError );
      Response::sendContentType( ContentType::Json );
      exit( $this->createExceptionBody( $e ) );
    }
  }

  // #MARK: Exceptions
  /**
   * Create a JSON string from an exception
   *
   * @param  mixed $e
   * @return string
   */
  protected function createExceptionBody( \Throwable $e ): string
  {
    $this->logger->error( "Exception in PersistRest", ['exception' => $e->__toString()] );
    // don't reveal internal errors
    if( $e instanceof \Kingsoft\DB\DatabaseException ) {
      return json_encode( [
        'result'  => 'error',
        'code'    => $e->getCode(),
        'type'    => 'DatabaseException',
        'message' => 'Internal error'
      ] );
    }
    // PHP errors (TypeError, ...) carry file paths in their message
    if( $e instanceof \Error ) {
      return json_encode( [
        'result'  => 'error',
        'code'    => 0,
        'type'    => 'Error',
        'message' => 'Internal error'
      ] );
    }
    return json_encode( [
      'result'  => 'error',
      'code'    => $e->getCode(),
      'type'    => get_class( $e ),
      'message' => $e->getMessage(),
    ] );
  }

  // #MARK: Payload
  /**
   * Read the request body as a JSON object
   *
   * @return array the decoded object
   * @throws \InvalidArgumentException when the body is missing, not valid JSON or not a JSON object
   */
  protected static function readJsonObject(): array
  {
    return self::decodeJsonObject( file_get_contents( 'php://input' ) );
  }

  /**
   * Decode a request body that must be a JSON object
   *
   * @param string|false $body raw request body
   * @return array the decoded object
   * @throws \InvalidArgumentException when the body is missing, not valid JSON or not a JSON object
   */
  public static function decodeJsonObject( string|false $body ): array
  {
    if( $body === false || trim( $body ) === '' ) {
      throw new \InvalidArgumentException( "Payload missing" );
    }
    $input = json_decode( $body, true );
    if( json_last_error() !== JSON_ERROR_NONE ) {
      throw new \InvalidArgumentException( "Payload is not valid JSON: " . json_last_error_msg() );
    }
    if( !is_array( $input ) || ( $input !== [] && array_is_list( $input ) ) ) {
      throw new \InvalidArgumentException( "Payload must be a JSON object" );
    }
    return $input;
  }

  // #MARK: Resource handling
  /**
   * Get a resource by id
   * @return PersistBase
   * @throws \Exception, \InvalidArgumentException, \Kingsoft\DB\DatabaseException, \Kingsoft\Persist\RecordNotFoundException
   * side effect: sends a response and exits if the resource is not found
   */
  protected function getResource(): PersistBase
  {
    if( !isset( $this->request->id ) ) {
      $this->logger->info( "Id not set", ['ressource' => $this->request->resource] );
      Response::sendStatusCode( StatusCode::BadRequest );
      Response::sendMessage( 'error', 0, 'No id provided' );
      trigger_error( "no id" );
      exit();
    }
    if( $resourceObject = $this->request->newResource( $this->request->id ) and $resourceObject->isRecord() ) {
      return $resourceObject;

    } else {
      $this->logger->info( "Not found", ['ressource' => $this->request->resource, 'id' => $this->request->id ?? ''] );

      Response::sendStatusCode( StatusCode::NotFound );
      Response::sendContentType( ContentType::Json );
      $payload = [
        'result'   => 'error',
        'message'  => 'Resource not found',
        'resource' => $this->request->resource,
        'id'       => $this->request->id ?? '?',
      ];
      Response::sendPayload( $payload );
      exit();
    }
  }
  // #MARK: Methods get
  public function get(): void
  {
    try {
      $result = [];
      if( $this->request->id ) {
        /* get one element by key */
        $this->logger->debug( "Get one", ['ressource' => $this->request->resource, 'id' => $this->request->id] );
        $this->doGetOne();
      }
      if( isset( $this->request->query ) and is_array( $this->request->query ) ) {
        /**
         * no key provided, return all or selection
         * paging would be nice here
         */
        $this->logger->debug( "Get many", ['ressource' => $this->request->resource, 'query' => $this->request->query] );
        $this->doGetMany();

      }
      /**
       * no key provided, return all
       * paging would be nice here
       */
      $this->logger->debug( "Get all", ['ressource' => $this->request->resource] );
      $this->doGetAll();
    } catch ( \Exception $e ) {
      $this->logger->error( "Exception in get()", ['ressource' => $this->request->resource] );

      Response::sendStatusCode( StatusCode::BadRequest );
      Response::sendMessage(
        StatusCode::toString( StatusCode::BadRequest ),
        StatusCode::BadRequest->value,
        "Could nor process request, {$e->getMessage()}" );
    }
  }
  /**
   * Get a single record by id
   *
   * @return void
   */
  function doGetOne(): void
  {
    if( $resourceObject = $this->getResource() ) {
      $this->request->checkPreconditions( $resourceObject->getStateHash() );
      Response::sendStatusCode( StatusCode::OK );
      $payload = $resourceObject->getArrayCopy();
      Response::sendPayload( $payload, [$resourceObject, "getStateHash"] );
    }

  }

  // #MARK: Methods getMany

  /**
   * Build the base URL including protocol, host and port
   *
   * @return string
   */
  private function getBaseUrl(): string
  {
    $protocol = isset( $_SERVER[ 'HTTPS' ] ) && $_SERVER[ 'HTTPS' ] !== 'off' ? 'https://' : 'http://';
    $host     = $_SERVER[ 'SERVER_NAME' ] ?? $_SERVER[ 'HTTP_HOST' ] ?? 'localhost';
    
    // Get port with validation
    $portValue   = $_SERVER[ 'SERVER_PORT' ] ?? 80;
    $port        = filter_var( $portValue, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1, 'max_range' => 65535 ] ] );
    if( $port === false ) {
      $port = 80; // fallback to default HTTP port if invalid
    }
    
    // Only include port if it's not the default port for the protocol
    $defaultPort = ( $protocol === 'https://' ) ? 443 : 80;
    $portPart    = ( $port !== $defaultPort ) ? ':' . $port : '';
    
    return $protocol . $host . $portPart;
  }

  /**
   * Get multiple records by criteria
   *
   * @return void
   * @throws \Exception, \InvalidArgumentException, \Kingsoft\DB\DatabaseException, \Kingsoft\Persist\RecordNotFoundException
   */
  function getResourceList( \Generator $resourceGenerator ): void
  {
    $records   = [];
    $keys      = [];
    $row_count = SETTINGS[ 'api' ][ 'maxresults' ] ?? 10;
    if( $this->request->limit > 0 ) {
      $row_count = $this->request->limit;
    }
    $offset  = $this->request->offset;
    $partial = false;

    foreach( $resourceGenerator as $resourceObject ) {
      // Skip until offset
      if( ( $offset-- ) > 0 ) {
        $this->logger->debug( 'skipping...', ['offset' => $offset] );
        continue;
      }
      if( !$row_count-- ) {
        $partial = true;
        break; // limit the number of rows returned (paging would be nice here) 
      }
      $records[] = $resourceObject->getArrayCopy();
      $keys[]    = $resourceObject->getKeyValue();
    }

    $count = count( $keys );
    Response::sendStatusCode( StatusCode::OK );
    if( $count > 0 ) {
      // Here we should allow for paging
      header( 'Content-Range: keys ' . $keys[ 0 ] . '-' . $keys[$count - 1] );
      $first = $keys[ 0 ];
      $last  = $keys[$count - 1];
    } else {
      $first = null;
      $last  = null;
    }
    
    // Page size: the requested limit, otherwise the maxresults setting
    $pageSize = $this->request->limit > 0 ? $this->request->limit : ( SETTINGS[ 'api' ][ 'maxresults' ] ?? 10 );

    $payload = [
      'partial'   => $partial,
      'first'     => $first,
      'last'      => $last,
      'count'     => $count,
    ];
    if( $this->hateoasLinks ) {
      $payload['links'] = self::pageLinks(
        $this->getBaseUrl(),
        $this->request->resource,
        $this->request->offset,
        $pageSize,
        $partial,
        parse_url( $_SERVER[ 'REQUEST_URI' ] ?? '', PHP_URL_QUERY ) ?: null
      );
    }
    $payload['resources'] = $records;
    // same ETag as Response::sendPayload() sends for this payload
    $this->request->checkPreconditions( sha1( serialize( $payload ) ) );
    Response::sendPayload( $payload ); //exits
  }

  /**
   * HATEOAS links for a list response
   *
   * The filter is copied from the request as sent, so operators such as
   * name=>5 or name=!x survive. prev-page is only given when there are
   * records before this page, next-page only when there are more after it.
   *
   * @param string  $baseUrl  protocol, host and port
   * @param string  $resource resource name
   * @param int     $offset   offset of this page
   * @param int     $pageSize number of records per page
   * @param bool    $partial  true if more records follow this page
   * @param ?string $query    raw query string of the request, without '?'
   * @return array[] list of ['name', 'href', 'method']
   */
  public static function pageLinks(
    string $baseUrl,
    string $resource,
    int $offset,
    int $pageSize,
    bool $partial,
    ?string $query
  ): array {
    $query = ( $query !== null && $query !== '' ) ? "?$query" : '';
    $page  = fn( int $pageOffset ) => "$baseUrl/$resource" . "[{$pageOffset},{$pageSize}]" . $query;

    $links = [
      [
        'name'   => 'single',
        'href'   => "$baseUrl/$resource/" . '${id}',
        'method' => 'GET'
      ]
    ];
    if( $offset > 0 ) {
      $links[] = [
        'name'   => 'prev-page',
        'href'   => $page( max( 0, $offset - $pageSize ) ),
        'method' => 'GET'
      ];
    }
    if( $partial ) {
      $links[] = [
        'name'   => 'next-page',
        'href'   => $page( $offset + $pageSize ),
        'method' => 'GET'
      ];
    }
    return $links;
  }

  /**
   * dogetMany - get multiple records by criteria up to MAXROWS
   *
   * @return void
   */
  private function dogetMany()
  {
    // values are already URL-decoded by kingsoft/http; decoding again would
    // turn a like wildcard followed by hex digits (%ab) into a byte
    $this->getResourceList( $this->request->getResourceMethod( "findall" )->invoke( null, $this->request->query ) );
  }
  /**
   * Get all records up to MAXROWS
   *
   * @return void
   */
  function doGetAll(): void
  {
    $this->getResourceList( $this->request->getResourceMethod( "findall" )->invoke( null ) );
  }

  // #MARK: Methods post
  /**
   * post
   *
   * @throws \Exception, \InvalidArgumentException, \Kingsoft\DB\DatabaseException, \Kingsoft\Persist\RecordNotFoundException
   * @return void
   */
  public function post(): void
  {
    try {
      $input = self::readJsonObject();

      $resourceObject = $this->request->getResourceMethod( "createFromArray" )->invoke( null, $input );

      $this->logger->info( "Post", ['resource' => $this->request->resource, 'payload' => $input] );
      if( $resourceObject->freeze() ) {
        Response::sendStatusCode( StatusCode::OK );
        $payload = [
          'result'  => 'created',
          'message' => '',
          'id'      => $resourceObject->getKeyValue(),
          'ETag'    => $resourceObject->getStateHash()];
        Response::sendPayload( $payload, [$resourceObject, "getStateHash"] );
      }

      $this->logger->info( "Error in post", ['payload' => $input] );

      Response::sendStatusCode( StatusCode::InternalServerError );
      Response::sendMessage( 'error', 0, 'Internal error' );
    } catch ( \Exception $e ) {
      $this->logger->error( "Exception in post()", ['ressource' => $this->request->resource] );

      Response::sendStatusCode( StatusCode::BadRequest );
      Response::sendMessage(
        StatusCode::toString( StatusCode::BadRequest ),
        StatusCode::BadRequest->value,
        "Could nor process request, {$e->getMessage()}" );
    }
  }

  // #MARK: Methods put

  /**
   * put
   *
   * @throws \Exception, \InvalidArgumentException, \Kingsoft\DB\DatabaseException, \Kingsoft\Persist\RecordNotFoundException
   * @return void
   */
  public function put(): void
  {
    try {
      if( $resourceObject = $this->getResource() ) {
        $this->request->checkPreconditions( $resourceObject->getStateHash() );

        $input = self::readJsonObject();
        $resourceObject->setFromArray( $input );

        $this->logger->info( "Put", ['resource' => $this->request->resource, 'id' => $resourceObject->getKeyValue(), 'payload' => $input] );
        if( $result = $resourceObject->freeze() ) {
          Response::sendStatusCode( StatusCode::OK );
          $payload = ['id' => $resourceObject->getKeyValue(), 'result' => $result];
          Response::sendPayLoad( $payload, [$resourceObject, "getStateHash"] );

        }

        $this->logger->info( "Error in put", ['payload' => $input] );

        Response::sendStatusCode( StatusCode::InternalServerError );
        Response::sendMessage( 'error', 0, 'Internal error' );

      }
    } catch ( \Exception $e ) {
      $this->logger->error( "Exception in put()", ['resource' => $this->request->resource] );

      Response::sendStatusCode( StatusCode::BadRequest );
      Response::sendMessage(
        StatusCode::toString( StatusCode::BadRequest ),
        StatusCode::BadRequest->value,
        "Could nor process request, {$e->getMessage()}" );
    }
  }

  /**
   * Summary of patch, do a put
   */
  public function patch(): void
  {
    $this->put();
  }


  // #MARK: Methods delete

  /**
   * delete
   *
   * @throws \Exception, \InvalidArgumentException, \Kingsoft\DB\DatabaseException, \Kingsoft\Persist\RecordNotFoundException
   * @return void
   */
  public function delete(): void
  {
    try {
      /**@var \Kingsoft\Persist\Db\DBPersistTrait $resourceObject */
      if( $resourceObject = $this->getResource() ) {
        $this->request->checkPreconditions( $resourceObject->getStateHash() );
        Response::sendStatusCode( StatusCode::OK );

        $this->logger->info( "Delete", ['resource' => $this->request->resource, 'id' => $resourceObject->getKeyValue()] );
        $payload = ['id' => $resourceObject->getKeyValue(), 'result' => $resourceObject->delete()];
        Response::sendPayLoad( $payload );
      }
    } catch ( \Exception $e ) {
      $this->logger->error( "Exception in delete()", ['ressource' => $this->request->resource] );

      Response::sendStatusCode( StatusCode::BadRequest );
      Response::sendMessage(
        StatusCode::toString( StatusCode::BadRequest ),
        StatusCode::BadRequest->value,
        "Could nor process request, {$e->getMessage()}" );
    }
  }

  // #MARK: Methods head

  /**
   * head
   *
   * @throws \Exception, \InvalidArgumentException, \Kingsoft\DB\DatabaseException, \Kingsoft\Persist\RecordNotFoundException
   * @return void
   */
  public function head(): void
  {
    try {
      if( $resourceObject = $this->getResource() ) {
        $null = null;
        $this->request->checkPreconditions( $resourceObject->getStateHash() );
        Response::sendStatusCode( StatusCode::NoContent );
        Response::sendPayload( $null, [$resourceObject, "getStateHash"] );
      }
    } catch ( \Exception $e ) {
      $this->logger->error( "Exception in head()", ['ressource' => $this->request->resource] );

      Response::sendStatusCode( StatusCode::BadRequest );
      Response::sendMessage(
        StatusCode::toString( StatusCode::BadRequest ),
        StatusCode::BadRequest->value,
        "Could nor process request, {$e->getMessage()}" );
    }
    Response::sendStatusCode( StatusCode::NotFound );
    exit();
  }

  // #MARK: Methods options
  /**
   * Handling the OPTION request for preflight
   * Sending the allowed headers and exit
   */
  public function options(): void
  {
    $this->logger->info( "Handle OPTION" );
    header( 'Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Origen, Access-Control-Request-Method, Origin' );
    if( null !== $maxAge = $this->getMaxAge() )
      header( 'Access-Control-Max-Age: ' . $maxAge );
    Response::sendStatusCode( StatusCode::NoContent );
    exit;
  }

}
