<?php

namespace MediaWiki\Extension\Sentry;

use Wikimedia\ObjectCache\MemcachedPeclBagOStuff;

/** Time PECL backend operations without collecting keys, values or CAS tokens. */
final class TracingMemcached extends MemcachedPeclBagOStuff {
	/** @inheritDoc */
	protected function doGet( $key, $flags = 0, &$casToken = null ) {
		$scope = Hooks::spans()?->memcached( 'get' );
		return parent::doGet( $key, $flags, $casToken );
	}

	/** @inheritDoc */
	protected function doSet( $key, $value, $exptime = 0, $flags = 0 ) {
		$scope = Hooks::spans()?->memcached( 'set' );
		return parent::doSet( $key, $value, $exptime, $flags );
	}

	/** @inheritDoc */
	protected function doCas( $casToken, $key, $value, $exptime = 0, $flags = 0 ) {
		$scope = Hooks::spans()?->memcached( 'cas' );
		return parent::doCas( $casToken, $key, $value, $exptime, $flags );
	}

	/** @inheritDoc */
	protected function doDelete( $key, $flags = 0 ) {
		$scope = Hooks::spans()?->memcached( 'delete' );
		return parent::doDelete( $key, $flags );
	}

	/** @inheritDoc */
	protected function doAdd( $key, $value, $exptime = 0, $flags = 0 ) {
		$scope = Hooks::spans()?->memcached( 'add' );
		return parent::doAdd( $key, $value, $exptime, $flags );
	}

	/** @inheritDoc */
	protected function doIncrWithInitAsync( $key, $exptime, $step, $init ) {
		$scope = Hooks::spans()?->memcached( 'incr' );
		return parent::doIncrWithInitAsync( $key, $exptime, $step, $init );
	}

	/** @inheritDoc */
	protected function doIncrWithInitSync( $key, $exptime, $step, $init ) {
		$scope = Hooks::spans()?->memcached( 'incr' );
		return parent::doIncrWithInitSync( $key, $exptime, $step, $init );
	}

	/** @inheritDoc */
	protected function doGetMulti( array $keys, $flags = 0 ) {
		$scope = Hooks::spans()?->memcached( 'getmulti' );
		return parent::doGetMulti( $keys, $flags );
	}

	/** @inheritDoc */
	protected function doSetMulti( array $data, $exptime = 0, $flags = 0 ) {
		$scope = Hooks::spans()?->memcached( 'setmulti' );
		return parent::doSetMulti( $data, $exptime, $flags );
	}

	/** @inheritDoc */
	protected function doDeleteMulti( array $keys, $flags = 0 ) {
		$scope = Hooks::spans()?->memcached( 'deletemulti' );
		return parent::doDeleteMulti( $keys, $flags );
	}

	/** @inheritDoc */
	protected function doChangeTTL( $key, $exptime, $flags ) {
		$scope = Hooks::spans()?->memcached( 'changettl' );
		return parent::doChangeTTL( $key, $exptime, $flags );
	}
}
