<?php

namespace MediaWiki\Extension\Sentry;

use MediaWiki\Parser\ParserOutput;
use Sentry\State\HubInterface;
use Sentry\Tracing\Span;
use Sentry\Tracing\SpanContext;
use Sentry\Tracing\SpanStatus;
use Sentry\Tracing\Transaction;
use Throwable;
use Wikimedia\ScopedCallback;

/** One recorder per sampled web transaction. */
final class RequestSpans {
	private const MIN_CACHE_SECONDS = 0.001;

	private array $remaining;
	private array $totals = [];

	public function __construct(
		private HubInterface $hub,
		private Transaction $transaction,
		int $maxIoSpans,
		int $maxParserSpans
	) {
		$this->remaining = [ 'io' => $maxIoSpans, 'parser' => $maxParserSpans ];
	}

	/** Mark the request when the extension omits the first span over the limit. */
	private function reserveSpan( string $group ): bool {
		if ( $this->remaining[$group] <= 0 ) {
			$this->totals["mw.spans.{$group}_limited"] = true;
			return false;
		}
		$this->remaining[$group]--;
		return true;
	}

	private function parent(): ?Span {
		$span = $this->hub->getSpan();
		return $span?->getTransaction() === $this->transaction && $span->getEndTimestamp() === null
			? $span : null;
	}

	/** MW releases the scope as soon as the database driver returns, also on exception. */
	public function query( string $query ): ?ScopedCallback {
		$parent = $this->parent();
		if ( !$parent ) {
			return null;
		}
		$start = microtime( true );
		return new ScopedCallback( function () use ( $parent, $query, $start ) {
			$end = microtime( true );
			$this->countIO( 'db', $end - $start );
			if ( !$this->reserveSpan( 'io' ) ) {
				return;
			}
			// Even generalized SQL can contain literals and comments. Only send an allowlisted
			// verb and a fingerprint for grouping repeated queries.
			preg_match( '/^\s*(?:role-primary:\s*)?(SELECT|INSERT|UPDATE|DELETE|REPLACE|SET|BEGIN|COMMIT|ROLLBACK)\b/i',
				$query, $matches );
			$verb = strtoupper( $matches[1] ?? 'SQL' );
			$fingerprint = substr( hash( 'sha256', $query ), 0, 16 );
			$parent->startChild( SpanContext::make()->setOp( 'db.sql.query' )
				->setDescription( "$verb $fingerprint" )->setStartTimestamp( $start )
				->setData( [ 'db.operation' => $verb ] ) )->finish( $end );
		} );
	}

	public function memcached( string $operation ): ?ScopedCallback {
		$parent = $this->parent();
		if ( !$parent ) {
			return null;
		}
		$start = microtime( true );
		return new ScopedCallback( function () use ( $parent, $operation, $start ) {
			$end = microtime( true );
			$this->countIO( 'memcached', $end - $start );
			if ( $end - $start < self::MIN_CACHE_SECONDS || !$this->reserveSpan( 'io' ) ) {
				return;
			}
			$parent->startChild( SpanContext::make()->setOp( "cache.$operation" )
				->setDescription( "Memcached $operation" )->setStartTimestamp( $start )
				->setData( [ 'cache.system' => 'memcached' ] ) )->finish( $end );
		} );
	}

	private function countIO( string $type, float $duration ): void {
		$this->totals["mw.$type.count"] = ( $this->totals["mw.$type.count"] ?? 0 ) + 1;
		$this->totals["mw.$type.duration_ms"] = ( $this->totals["mw.$type.duration_ms"] ?? 0 ) + 1000 * $duration;
	}

	public function finish(): void {
		$this->transaction->setData( $this->totals );
	}

	/** Keep nested database/cache work under the active render or ParserCache lookup. */
	public function measure( string $op, string $description, callable $work ): mixed {
		$parent = $this->parent();
		if ( !$parent || !$this->reserveSpan( 'parser' ) ) {
			return $work( null );
		}

		$span = $parent->startChild( SpanContext::make()->setOp( $op )->setDescription( $description ) );
		$this->hub->setSpan( $span );
		try {
			return $work( $span );
		} catch ( Throwable $e ) {
			$span->setStatus( SpanStatus::internalError() );
			throw $e;
		} finally {
			$this->hub->setSpan( $parent );
			$span->finish();
		}
	}

	/** Parser::parse() can also run outside ContentRenderer, e.g. for API input text. */
	public function parserTiming( ParserOutput $output ): void {
		$parent = $this->parent();
		$wall = $output->getTimeProfile( 'wall' );
		if ( !$parent || $wall === null ) {
			return;
		}
		$data = [ 'mw.parser.wall_ms' => 1000 * $wall ];
		$cpu = $output->getTimeProfile( 'cpu' );
		if ( $cpu !== null ) {
			$data['mw.parser.cpu_ms'] = 1000 * $cpu;
		}
		if ( $parent->getOp() === 'mw.parser' ) {
			$parent->setData( $data );
		} elseif ( $this->reserveSpan( 'parser' ) ) {
			$end = microtime( true );
			$parent->startChild( SpanContext::make()->setOp( 'mw.parser' )->setDescription( 'Parser::parse' )
				->setStartTimestamp( max( $parent->getStartTimestamp(), $end - $wall ) )
				->setData( $data ) )->finish( $end );
		}
	}
}
