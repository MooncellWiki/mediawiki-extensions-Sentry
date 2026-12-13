<?php

namespace MediaWiki\Extension\Sentry\Tests;

use MediaWiki\Extension\Sentry\RequestSpans;
use MediaWiki\Parser\ParserOutput;
use MediaWikiUnitTestCase;
use Sentry\State\Hub;
use Sentry\Tracing\Transaction;
use Sentry\Tracing\TransactionContext;

/** @covers \MediaWiki\Extension\Sentry\RequestSpans */
class RequestSpansTest extends MediaWikiUnitTestCase {
	private Hub $hub;
	private Transaction $root;
	private RequestSpans $spans;

	protected function setUp(): void {
		parent::setUp();
		$this->hub = new Hub();
		$this->root = new Transaction( TransactionContext::make()->setSampled( true ), $this->hub );
		$this->root->initSpanRecorder();
		$this->hub->setSpan( $this->root );
		$this->spans = new RequestSpans( $this->hub, $this->root );
	}

	public function testSpanBudgetsKeepTotalsAndNeverSkipWork(): void {
		for ( $i = 0; $i < 150; $i++ ) {
			$this->spans->query( "SELECT a FROM t WHERE k = 'private'" );
		}
		$results = [];
		for ( $i = 0; $i < 25; $i++ ) {
			$results[] = $this->spans->measure( 'mw.parser', 'render', static fn () => $i );
		}
		$this->spans->finish();
		$this->assertSame( range( 0, 24 ), $results );
		$this->assertSame( 150, $this->root->getData( 'mw.db.count' ) );
		$this->assertGreaterThanOrEqual( 0, $this->root->getData( 'mw.db.duration_ms' ) );
		$children = array_slice( $this->root->getSpanRecorder()->getSpans(), 1 );
		$this->assertCount( 120, $children );
		$this->assertSame( 'mw.parser', $children[100]->getOp() );
		$this->assertSame( $this->root, $this->hub->getSpan() );
	}

	public function testParserOutsideContentRenderer(): void {
		$output = $this->createMock( ParserOutput::class );
		$output->method( 'getTimeProfile' )->willReturnMap( [ [ 'wall', 0.02 ], [ 'cpu', 0.015 ] ] );
		$this->root->setStartTimestamp( microtime( true ) - 1 );
		$this->spans->parserTiming( $output );
		$span = $this->root->getSpanRecorder()->getSpans()[1];
		$this->assertSame( 'mw.parser', $span->getOp() );
		$this->assertEqualsWithDelta( 0.02, $span->getEndTimestamp() - $span->getStartTimestamp(), 0.00001 );
		$this->assertSame( 15.0, $span->getData( 'mw.parser.cpu_ms' ) );
	}

	public function testForeignScopeIsLeftAlone(): void {
		$other = new Transaction( TransactionContext::make()->setSampled( true ), $this->hub );
		$this->hub->setSpan( $other );
		$this->assertNull( $this->spans->query( 'SELECT 1' ) );
		$this->assertNull( $this->spans->memcached( 'set' ) );
		$this->assertSame( 42, $this->spans->measure( 'mw.parser', 'test', static fn () => 42 ) );
		$this->assertSame( $other, $this->hub->getSpan() );
		$this->assertCount( 1, $this->root->getSpanRecorder()->getSpans() );
	}
}
