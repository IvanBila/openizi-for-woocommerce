'use strict';

const assert = require( 'node:assert' );
const { createHash } = require( 'node:crypto' );
const { readFileSync } = require( 'node:fs' );
const { join } = require( 'node:path' );
const test = require( 'node:test' );
const vm = require( 'node:vm' );

const context = { window: {}, TextEncoder };
vm.runInNewContext( readFileSync( join( __dirname, '../assets/js/qrcode.js' ), 'utf8' ), context );
const { encode } = context.window.openiziQrCode;

// Most bytes that fit in each version, from 1 to 40, at level M (ISO/IEC 18004).
const CAPACITY = [ 14, 26, 42, 62, 84, 106, 122, 152, 180, 213, 251, 287, 331, 362, 412, 450, 504, 560, 624, 666, 711, 779, 857, 911, 997, 1059, 1125, 1190, 1264, 1370, 1452, 1538, 1628, 1722, 1809, 1911, 1989, 2099, 2213, 2331 ];

function draw( text ) {
	return encode( text ).map( ( row ) => row.join( '' ) ).join( '\n' );
}

test( 'uses the smallest version that fits', () => {
	CAPACITY.forEach( ( length, i ) => {
		assert.strictEqual( encode( 'a'.repeat( length ) ).length, 21 + i * 4 );
		if ( i < 39 ) {
			assert.strictEqual( encode( 'a'.repeat( length + 1 ) ).length, 25 + i * 4 );
		}
	} );
} );

test( 'refuses a text that does not fit', () => {
	assert.throws( () => encode( 'a'.repeat( 2332 ) ), { name: 'RangeError' } );
} );

// The codes behind this hash were compared, module by module, with those of another QR code generator.
test( 'draws the same codes as when they were verified', () => {
	const hash = createHash( 'sha256' );
	CAPACITY.forEach( ( length ) => hash.update( draw( 'OpenIzi:0123456789/'.repeat( 130 ).slice( 0, length ) ) ) );
	assert.strictEqual( hash.digest( 'hex' ), '5be7f518817f4ec36422d35726424c3456aba906fa30ebc58ee0b040335ed75f' );
} );
