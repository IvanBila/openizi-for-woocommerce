/**
 * Draws a text as a QR code (ISO/IEC 18004), always as bytes and with error correction level M.
 */
( function () {
	'use strict';

	// Level M, versions 1 to 40: error correction bytes in each block, and number of blocks.
	var ECC_LENGTH = [ 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28 ];
	var BLOCKS = [ 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49 ];

	var MASKS = [
		function ( x, y ) { return ( x + y ) % 2; },
		function ( x, y ) { return y % 2; },
		function ( x ) { return x % 3; },
		function ( x, y ) { return ( x + y ) % 3; },
		function ( x, y ) { return ( Math.floor( x / 3 ) + Math.floor( y / 2 ) ) % 2; },
		function ( x, y ) { return ( x * y ) % 2 + ( x * y ) % 3; },
		function ( x, y ) { return ( ( x * y ) % 2 + ( x * y ) % 3 ) % 2; },
		function ( x, y ) { return ( ( x + y ) % 2 + ( x * y ) % 3 ) % 2; },
	];

	function alignmentPositions( version ) {
		if ( version === 1 ) {
			return [];
		}
		var count = Math.floor( version / 7 ) + 2;
		var step = Math.floor( ( version * 8 + count * 3 + 5 ) / ( count * 4 - 4 ) ) * 2;
		var positions = [];
		for ( var i = 0; i < count - 1; i++ ) {
			positions.unshift( version * 4 + 10 - i * step );
		}
		return [ 6 ].concat( positions );
	}

	// Bytes that fit in the symbol, error correction included.
	function totalBytes( version ) {
		var bits = ( 16 * version + 128 ) * version + 64;
		if ( version > 1 ) {
			var count = Math.floor( version / 7 ) + 2;
			bits -= ( 25 * count - 10 ) * count - 55;
		}
		if ( version > 6 ) {
			bits -= 36;
		}
		return Math.floor( bits / 8 );
	}

	function dataBytes( version ) {
		return totalBytes( version ) - ECC_LENGTH[ version - 1 ] * BLOCKS[ version - 1 ];
	}

	// Length indicator, in bytes, after the 4 bits of the mode.
	function lengthSize( version ) {
		return version < 10 ? 1 : 2;
	}

	function chooseVersion( length ) {
		for ( var version = 1; version <= 40; version++ ) {
			// The mode and the 4 closing bits take one more byte.
			if ( length + lengthSize( version ) + 1 <= dataBytes( version ) ) {
				return version;
			}
		}
		throw new RangeError( 'The text is too long for a QR code.' );
	}

	function encodeData( bytes, version ) {
		var nibbles = [ 4 ];
		for ( var i = lengthSize( version ) * 2 - 1; i >= 0; i-- ) {
			nibbles.push( ( bytes.length >> ( i * 4 ) ) & 15 );
		}
		bytes.forEach( function ( value ) {
			nibbles.push( value >> 4, value & 15 );
		} );
		nibbles.push( 0 );

		var data = [];
		for ( var n = 0; n < nibbles.length; n += 2 ) {
			data.push( nibbles[ n ] * 16 + nibbles[ n + 1 ] );
		}
		for ( var pad = 0xec; data.length < dataBytes( version ); pad ^= 0xec ^ 0x11 ) {
			data.push( pad );
		}
		return data;
	}

	// Multiplication in GF(2^8) modulo 0x11d.
	function multiply( a, b ) {
		var result = 0;
		for ( var i = 7; i >= 0; i-- ) {
			result = ( result << 1 ) ^ ( ( result >> 7 ) * 0x11d );
			result ^= ( ( b >> i ) & 1 ) * a;
		}
		return result;
	}

	function generator( degree ) {
		var result = [ 1 ];
		for ( var i = 0, root = 1; i < degree; i++, root = multiply( root, 2 ) ) {
			result.push( 0 );
			for ( var j = result.length - 1; j > 0; j-- ) {
				result[ j ] ^= multiply( result[ j - 1 ], root );
			}
		}
		return result.slice( 1 );
	}

	function errorCorrection( block, divisor ) {
		var rest = divisor.map( function () {
			return 0;
		} );
		block.forEach( function ( value ) {
			var factor = value ^ rest.shift();
			rest.push( 0 );
			divisor.forEach( function ( coefficient, i ) {
				rest[ i ] ^= multiply( coefficient, factor );
			} );
		} );
		return rest;
	}

	// Takes one byte from each block in turn.
	function interleave( blocks ) {
		var result = [];
		var longest = blocks[ blocks.length - 1 ].length;
		for ( var i = 0; i < longest; i++ ) {
			blocks.forEach( function ( block ) {
				if ( i < block.length ) {
					result.push( block[ i ] );
				}
			} );
		}
		return result;
	}

	function addErrorCorrection( data, version ) {
		var count = BLOCKS[ version - 1 ];
		var divisor = generator( ECC_LENGTH[ version - 1 ] );
		var length = Math.floor( data.length / count );
		var shortBlocks = count - ( data.length % count );
		var blocks = [];
		for ( var i = 0, start = 0; i < count; i++ ) {
			var end = start + length + ( i < shortBlocks ? 0 : 1 );
			blocks.push( data.slice( start, end ) );
			start = end;
		}
		return interleave( blocks ).concat( interleave( blocks.map( function ( block ) {
			return errorCorrection( block, divisor );
		} ) ) );
	}

	function checkBits( value, length, polynomial ) {
		var rest = value;
		for ( var i = 0; i < length; i++ ) {
			rest = ( rest << 1 ) ^ ( ( rest >> ( length - 1 ) ) * polynomial );
		}
		return ( value << length ) | rest;
	}

	function emptyGrid( size ) {
		return Array.from( { length: size }, function () {
			return new Array( size ).fill( null );
		} );
	}

	function drawFormat( grid, mask ) {
		var size = grid.length;
		// Level M is 0, so only the mask remains.
		var bits = checkBits( mask, 10, 0x537 ) ^ 0x5412;
		for ( var i = 0; i < 15; i++ ) {
			var dark = ( bits >> i ) & 1;
			// Around the top left corner, without the timing lines.
			if ( i < 8 ) {
				grid[ i < 6 ? i : i + 1 ][ 8 ] = dark;
				grid[ 8 ][ size - 1 - i ] = dark;
			} else {
				grid[ 8 ][ i === 8 ? 7 : 14 - i ] = dark;
				grid[ size - 15 + i ][ 8 ] = dark;
			}
		}
		grid[ size - 8 ][ 8 ] = 1;
	}

	function drawPatterns( grid, version ) {
		var size = grid.length;
		var i;

		for ( i = 0; i < size; i++ ) {
			grid[ 6 ][ i ] = grid[ i ][ 6 ] = ( i + 1 ) % 2;
		}

		[ [ 3, 3 ], [ size - 4, 3 ], [ 3, size - 4 ] ].forEach( function ( center ) {
			for ( var dy = -4; dy <= 4; dy++ ) {
				for ( var dx = -4; dx <= 4; dx++ ) {
					var x = center[ 0 ] + dx;
					var y = center[ 1 ] + dy;
					var ring = Math.max( Math.abs( dx ), Math.abs( dy ) );
					if ( x >= 0 && x < size && y >= 0 && y < size ) {
						grid[ y ][ x ] = ring === 2 || ring === 4 ? 0 : 1;
					}
				}
			}
		} );

		var positions = alignmentPositions( version );
		positions.forEach( function ( y ) {
			positions.forEach( function ( x ) {
				// The three corners already have a finder pattern.
				if ( ( x === 6 && ( y === 6 || y === size - 7 ) ) || ( y === 6 && x === size - 7 ) ) {
					return;
				}
				for ( var dy = -2; dy <= 2; dy++ ) {
					for ( var dx = -2; dx <= 2; dx++ ) {
						grid[ y + dy ][ x + dx ] = Math.max( Math.abs( dx ), Math.abs( dy ) ) === 1 ? 0 : 1;
					}
				}
			} );
		} );

		if ( version > 6 ) {
			var bits = checkBits( version, 12, 0x1f25 );
			for ( i = 0; i < 18; i++ ) {
				var far = size - 11 + ( i % 3 );
				var near = Math.floor( i / 3 );
				grid[ near ][ far ] = grid[ far ][ near ] = ( bits >> i ) & 1;
			}
		}
	}

	// Modules left for the data, in zigzag from the bottom right corner.
	function dataModules( grid ) {
		var size = grid.length;
		var modules = [];
		var up = true;
		for ( var right = size - 1; right > 0; right -= 2 ) {
			if ( right === 6 ) {
				right = 5;
			}
			for ( var i = 0; i < size; i++ ) {
				var y = up ? size - 1 - i : i;
				for ( var x = right; x > right - 2; x-- ) {
					if ( grid[ y ][ x ] === null ) {
						modules.push( [ x, y ] );
					}
				}
			}
			up = ! up;
		}
		return modules;
	}

	// Lower is easier to scan.
	function penalty( grid ) {
		var size = grid.length;
		var columns = grid.map( function ( row, x ) {
			return grid.map( function ( line ) {
				return line[ x ];
			} );
		} );
		var score = 0;
		var dark = 0;

		grid.concat( columns ).forEach( function ( line ) {
			var text = line.join( '' );
			( text.match( /0{5,}|1{5,}/g ) || [] ).forEach( function ( run ) {
				score += run.length - 2;
			} );
			for ( var i = 0; i + 11 <= size; i++ ) {
				var part = text.substr( i, 11 );
				if ( part === '10111010000' || part === '00001011101' ) {
					score += 40;
				}
			}
		} );

		for ( var y = 0; y < size; y++ ) {
			for ( var x = 0; x < size; x++ ) {
				dark += grid[ y ][ x ];
				if ( x && y && grid[ y ][ x ] === grid[ y - 1 ][ x ] && grid[ y ][ x ] === grid[ y ][ x - 1 ] && grid[ y ][ x ] === grid[ y - 1 ][ x - 1 ] ) {
					score += 3;
				}
			}
		}
		return score + Math.floor( Math.abs( dark / ( size * size ) - 0.5 ) * 20 ) * 10;
	}

	/**
	 * Returns the rows of the QR code: 1 is dark, 0 is light.
	 */
	function encode( text ) {
		var bytes = Array.from( new TextEncoder().encode( text ) );
		var version = chooseVersion( bytes.length );
		var codewords = addErrorCorrection( encodeData( bytes, version ), version );
		var base = emptyGrid( version * 4 + 17 );
		drawPatterns( base, version );
		drawFormat( base, 0 );
		var modules = dataModules( base );

		var best = null;
		var lowest = Infinity;
		MASKS.forEach( function ( isLight, mask ) {
			var grid = base.map( function ( row ) {
				return row.slice();
			} );
			drawFormat( grid, mask );
			modules.forEach( function ( module, i ) {
				// The last modules of some versions have no data.
				var bit = ( codewords[ i >> 3 ] >> ( 7 - ( i & 7 ) ) ) & 1;
				grid[ module[ 1 ] ][ module[ 0 ] ] = bit ^ ( isLight( module[ 0 ], module[ 1 ] ) ? 0 : 1 );
			} );
			var score = penalty( grid );
			if ( score < lowest ) {
				lowest = score;
				best = grid;
			}
		} );
		return best;
	}

	/**
	 * Returns an image element with the QR code and its 4 module margin.
	 */
	function createImage( text, label ) {
		var grid = encode( text );
		var size = grid.length + 8;
		var path = '';
		grid.forEach( function ( row, y ) {
			row.forEach( function ( dark, x ) {
				if ( dark ) {
					path += 'M' + ( x + 4 ) + ' ' + ( y + 4 ) + 'h1v1h-1z';
				}
			} );
		} );

		var image = document.createElement( 'img' );
		image.width = image.height = size * 8;
		image.alt = label;
		image.src = 'data:image/svg+xml,' + encodeURIComponent(
			'<svg xmlns="http://www.w3.org/2000/svg" width="' + size * 8 + '" height="' + size * 8 + '" viewBox="0 0 ' + size + ' ' + size + '" shape-rendering="crispEdges">' +
			'<path fill="#fff" d="M0 0h' + size + 'v' + size + 'H0z"/><path d="' + path + '"/></svg>'
		);
		return image;
	}

	window.openiziQrCode = { encode: encode, createImage: createImage };
} )();
