<?php
/**
 * Standalone verification tests for ChipToFleetManagementTranspiler::verify_signature().
 * Run from the repository root: php tests/verify-signature-test.php
 */

chdir( __DIR__ . '/..' );
set_include_path( __DIR__ . '/stubs' . PATH_SEPARATOR . get_include_path() );

require_once __DIR__ . '/../Libraries/ChipToFleetManagementTranspiler.php';

$key = openssl_pkey_new( array(
  'private_key_bits' => 2048,
  'private_key_type' => OPENSSL_KEYTYPE_RSA,
) );

if ( $key === false ) {
  fwrite( STDERR, "Unable to generate test key\n" );
  exit( 1 );
}

$details = openssl_pkey_get_details( $key );
$public_key = $details['key'];
$content = '{"id":"test-purchase","reference":"ORDER-1","status":"paid"}';

openssl_sign( $content, $signature_raw, $key, OPENSSL_ALGO_SHA256 );
$signature = base64_encode( $signature_raw );

$reflection = new ReflectionClass( 'ChipToFleetManagementTranspiler' );
$instance = $reflection->newInstanceWithoutConstructor();
$method = $reflection->getMethod( 'verify_signature' );
$method->setAccessible( true );

$failures = 0;
$check = function ( $name, $expected, $actual ) use ( &$failures ) {
  if ( $expected !== $actual ) {
    fwrite( STDERR, "FAIL: {$name} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
    $failures++;
  }
};

$check( 'valid signature', true, $method->invoke( $instance, $content, $signature, $public_key ) );
$check( 'tampered body', false, $method->invoke( $instance, $content . ' ', $signature, $public_key ) );
$check( 'garbage signature', false, $method->invoke( $instance, $content, 'not-base64-$$$', $public_key ) );
$check( 'empty key', false, $method->invoke( $instance, $content, $signature, '' ) );
$check( 'empty signature', false, $method->invoke( $instance, $content, '', $public_key ) );

if ( $failures > 0 ) {
  exit( 1 );
}

echo "OK: verify_signature tests passed\n";
