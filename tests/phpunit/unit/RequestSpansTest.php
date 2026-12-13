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
		$this->spans = new RequestSpans( $this->hub, $this->root, 100, 20 );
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

	public function testHigherLimitsAllowMoreSpansWithoutReportingTruncation(): void {
		$spans = new RequestSpans( $this->hub, $this->root, 125, 30 );
		for ( $i = 0; $i < 125; $i++ ) {
			$spans->query( 'SELECT 1' );
		}
		for ( $i = 0; $i < 30; $i++ ) {
			$spans->measure( 'mw.parser', 'render', static fn () => true );
		}
		$spans->finish();
		$this->assertCount( 156, $this->root->getSpanRecorder()->getSpans() );
		$this->assertArrayNotHasKey( 'mw.spans.io_limited', $this->root->getData() );
		$this->assertArrayNotHasKey( 'mw.spans.parser_limited', $this->root->getData() );
	}

	public function testSharedIoLimitAndDisabledParser(): void {
		$spans = new RequestSpans( $this->hub, $this->root, 1, 0 );
		$spans->query( 'SELECT 1' );
		$scope = $spans->memcached( 'get' );
		usleep( 3000 );
		unset( $scope );
		$output = $this->createMock( ParserOutput::class );
		$output->method( 'getTimeProfile' )->willReturn( 0.02 );
		$spans->parserTiming( $output );
		$spans->finish();
		$this->assertCount( 2, $this->root->getSpanRecorder()->getSpans() );
		$this->assertSame( 1, $this->root->getData( 'mw.memcached.count' ) );
		$this->assertTrue( $this->root->getData( 'mw.spans.io_limited' ) );
		$this->assertTrue( $this->root->getData( 'mw.spans.parser_limited' ) );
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
