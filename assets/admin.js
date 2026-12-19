/* global DeltaMove, wp */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;
	var apiFetch = wp.apiFetch;

	// Inline config is JSON, but make sure the chunk size is a number.
	var CHUNK = parseInt( DeltaMove.chunk, 10 ) || 1048576;
	var STORE = 'deltamove_job_' + DeltaMove.home;
	var busy = false;

	function $( id ) {
		return document.getElementById( id );
	}

	function sleep( ms ) {
		return new Promise( function ( r ) {
			setTimeout( r, ms );
		} );
	}

	/**
	 * Normalize a failed request into an Error. `fatal` is true when the
	 * plugin itself answered with a reason, so retrying would not help.
	 */
	function toError( e ) {
		// Our own errors and REST permission errors won't change on retry.
		var ours = !! ( e && e.code && /^(deltamove|rest)_/.test( e.code ) );
		var message = e && e.message;
		if ( e && e.code === 'invalid_json' ) {
			// A web page came back instead of DeltaMove's reply.
			message = statusMessage( 0 );
		}
		var err = new Error( message || __( 'Lost connection to the site.', 'deltamove-migration-backup-pushpull' ) );
		err.code = e && e.code;
		err.fatal = ours;
		return err;
	}

	/**
	 * Explain a reply that came from the web server, a firewall or a CDN in
	 * front of WordPress rather than from DeltaMove.
	 *
	 * @param {number} status HTTP status code, or 0 when unknown.
	 */
	function statusMessage( status ) {
		if ( status === 413 ) {
			return __( 'This site\'s web server turned the request away as too large (HTTP 413). DeltaMove tries smaller pieces by itself; if it keeps failing, ask your host to raise the request size limit to 8 MB or more (client_max_body_size on nginx, LimitRequestBody on Apache).', 'deltamove-migration-backup-pushpull' );
		}
		if ( status === 401 || status === 403 || status === 406 || status === 429 ) {
			return sprintf(
				/* translators: %d: HTTP status code. */
				__( 'A firewall or security plugin on this site blocked DeltaMove\'s request (HTTP %d). Check its log for the blocked request and allow requests to /wp-json/deltamove/, or ask your host to.', 'deltamove-migration-backup-pushpull' ),
				status
			);
		}
		if ( status ) {
			return sprintf( /* translators: %d: HTTP status code. */ __( 'The server returned an error (%d).', 'deltamove-migration-backup-pushpull' ), status );
		}
		return __( 'This site sent back a web page instead of DeltaMove\'s reply. Usually a firewall, a security plugin or an upload size limit stopped the request. Check the firewall or security plugin, or ask your host to allow requests to /wp-json/deltamove/.', 'deltamove-migration-backup-pushpull' );
	}

	/**
	 * Call one of the plugin's REST routes as the logged-in user.
	 */
	function api( method, path, body ) {
		if ( method === 'DELETE' ) {
			// Many hosts and firewalls refuse DELETE requests, or drop the header
			// WordPress would use instead. The address always gets through.
			path += ( path.indexOf( '?' ) === -1 ? '?' : '&' ) + '_method=DELETE';
			method = 'POST';
		}
		var opts = { path: 'deltamove/v1/' + path, method: method };
		if ( body instanceof FormData ) {
			opts.body = body;
		} else if ( body ) {
			opts.data = body;
		}
		return apiFetch( opts ).catch( function ( e ) {
			throw toError( e );
		} );
	}

	/**
	 * Run a job step. Sent without the REST nonce on purpose, so WordPress
	 * treats it as logged out: the step is authorized by the job token, which
	 * still works after a restore has replaced the users table.
	 */
	function stepRequest( job ) {
		var body = new FormData();
		body.append( 'token', job.token );
		return fetch( DeltaMove.restUrl + 'jobs/' + job.job + '/step', {
			method: 'POST',
			body: body,
			credentials: 'same-origin',
		} ).then(
			function ( res ) {
				return res.json().then(
					function ( data ) {
						if ( res.ok ) {
							return data;
						}
						throw toError( data );
					},
					function () {
						throw toError( {
							message: statusMessage( res.ok ? 0 : res.status ),
						} );
					}
				);
			},
			function () {
				throw toError( null );
			}
		);
	}

	/**
	 * Retry temporary failures with growing pauses.
	 */
	function retry( fn, onRetry ) {
		var attempt = 0;
		function go() {
			return fn().catch( function ( err ) {
				if ( err.fatal || attempt >= 8 ) {
					throw err;
				}
				attempt++;
				var wait = Math.min( 15000, 1000 * Math.pow( 2, attempt - 1 ) );
				onRetry( err, wait );
				return sleep( wait ).then( go );
			} );
		}
		return go();
	}

	function retryNote( err, wait ) {
		return sprintf( /* translators: 1: error message, 2: seconds. */ __( '%1$s Retrying in %2$d seconds…', 'deltamove-migration-backup-pushpull' ), err.message, Math.round( wait / 1000 ) );
	}

	/* ------------------------------------------------------------ display */

	function esc( s ) {
		var d = document.createElement( 'div' );
		d.textContent = s === null || s === undefined ? '' : String( s );
		// innerHTML leaves quotes alone; escape them too so the result is safe in attributes.
		return d.innerHTML.replace( /"/g, '&quot;' ).replace( /'/g, '&#39;' );
	}

	/* -------------------------------------------------------------- parts */

	var ALL_PARTS = Object.keys( DeltaMove.parts );
	var PARTS_KEY = 'deltamove_parts';

	function selectedParts() {
		return Array.prototype.filter
			.call( document.querySelectorAll( '#deltamove-parts input' ), function ( el ) {
				return el.checked;
			} )
			.map( function ( el ) {
				return el.value;
			} );
	}

	function isAll( parts ) {
		return parts.length === ALL_PARTS.length;
	}

	function describeParts( parts ) {
		return parts
			.map( function ( p ) {
				return DeltaMove.parts[ p ] || p;
			} )
			.join( ', ' );
	}

	function hasDatabase( parts ) {
		return ! parts || parts.indexOf( 'database' ) !== -1;
	}

	/**
	 * The parts to use, or null (after saying why) when nothing is ticked.
	 */
	function partsOrWarn() {
		var parts = selectedParts();
		if ( ! parts.length ) {
			showResult( 'error', '<p>' + esc( __( 'Select at least one item under What to include.', 'deltamove-migration-backup-pushpull' ) ) + '</p>' );
			return null;
		}
		return parts;
	}

	/**
	 * What gets replaced, for confirmation messages.
	 */
	function replacesText( parts, target ) {
		if ( isAll( parts ) ) {
			return sprintf( /* translators: %s: site address. */ __( 'This replaces the database and wp-content files of %s.', 'deltamove-migration-backup-pushpull' ), target );
		}
		return sprintf( /* translators: 1: site address, 2: list such as Database, Media. */ __( 'This replaces only these parts of %1$s: %2$s.', 'deltamove-migration-backup-pushpull' ), target, describeParts( parts ) );
	}

	/**
	 * Tell screen reader users what is happening, without reading out
	 * every progress message.
	 */
	function announce( text ) {
		var region = $( 'deltamove-status' );
		region.textContent = '';
		setTimeout( function () {
			region.textContent = text;
		}, 100 );
	}

	var announced = 0;

	function showProgress( title ) {
		$( 'deltamove-result' ).hidden = true;
		$( 'deltamove-progress' ).hidden = false;
		$( 'deltamove-progress-title' ).textContent = title;
		announced = 0;
		setProgress( 0, __( 'Starting…', 'deltamove-migration-backup-pushpull' ) );
		announce( title );
		reveal( $( 'deltamove-progress' ) );
	}

	function setProgress( pct, msg ) {
		pct = Math.max( 0, Math.min( 100, Math.floor( pct ) ) );
		$( 'deltamove-bar' ).style.width = pct + '%';
		$( 'deltamove-bar-track' ).setAttribute( 'aria-valuenow', pct );
		$( 'deltamove-progress-pct' ).textContent = pct + '%';
		if ( msg !== undefined ) {
			$( 'deltamove-progress-msg' ).textContent = msg;
		}
		// Every quarter of the way.
		if ( pct >= announced + 25 && pct < 100 ) {
			announced = pct - ( pct % 25 );
			announce( sprintf( /* translators: %d: percentage. */ __( '%d%% done.', 'deltamove-migration-backup-pushpull' ), pct ) );
		}
	}

	function showResult( kind, html ) {
		$( 'deltamove-progress' ).hidden = true;
		var box = $( 'deltamove-result' );
		box.className = 'deltamove-result notice notice-' + kind;
		box.innerHTML = html;
		box.hidden = false;
		if ( kind === 'error' ) {
			box.setAttribute( 'role', 'alert' );
		} else {
			box.removeAttribute( 'role' );
		}
		reveal( box );
		// Move keyboard and screen reader focus to the outcome.
		box.focus( { preventScroll: true } );
	}

	// Push and pull start at the bottom of the screen; bring the outcome into view.
	function reveal( el ) {
		var r = el.getBoundingClientRect();
		if ( r.top < 0 || r.bottom > window.innerHeight ) {
			el.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		}
	}

	function warningsHtml( list ) {
		if ( ! list || ! list.length ) {
			return '';
		}
		return (
			'<details><summary>' +
			esc( sprintf( /* translators: %d: number of warnings. */ __( 'Warnings (%d)', 'deltamove-migration-backup-pushpull' ), list.length ) ) +
			'</summary><ul>' +
			list.map( function ( w ) {
				return '<li>' + esc( w ) + '</li>';
			} ).join( '' ) +
			'</ul></details>'
		);
	}

	function setBusy( on ) {
		busy = on;
		document.querySelectorAll( '.deltamove .button, .deltamove button' ).forEach( function ( el ) {
			el.classList.toggle( 'disabled', on );
			if ( el.tagName === 'BUTTON' ) {
				el.disabled = on;
			}
		} );
	}

	function fail( err ) {
		stopCountdown();
		setBusy( false );
		showResult( 'error', '<p><strong>' + esc( __( 'Something went wrong.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' + esc( err.message ) + '</p>' );
	}

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( busy ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* --------------------------------------------------------------- jobs */

	function remember( job ) {
		try {
			if ( job ) {
				localStorage.setItem( STORE, JSON.stringify( job ) );
			} else {
				localStorage.removeItem( STORE );
			}
		} catch ( e ) {}
	}

	/* ---------------------------------------------------------- countdown */

	var countdown = null;

	function clock( secs ) {
		secs = Math.max( 0, Math.round( secs ) );
		return Math.floor( secs / 60 ) + ':' + ( '0' + ( secs % 60 ) ).slice( -2 );
	}

	/**
	 * While the other site can't be reached, count down the time left
	 * before the transfer pauses.
	 */
	function showCountdown( message, secs ) {
		stopCountdown();
		var ends = Date.now() + secs * 1000;
		function tick() {
			$( 'deltamove-progress-msg' ).textContent =
				message + ' ' + sprintf( /* translators: %s: time left, such as 4:32. */ __( '%s left before the transfer pauses.', 'deltamove-migration-backup-pushpull' ), clock( ( ends - Date.now() ) / 1000 ) );
		}
		tick();
		countdown = setInterval( tick, 1000 );
		$( 'deltamove-progress' ).classList.add( 'deltamove-waiting' );
	}

	function stopCountdown() {
		if ( countdown ) {
			clearInterval( countdown );
			countdown = null;
		}
		$( 'deltamove-progress' ).classList.remove( 'deltamove-waiting' );
	}

	function runJob( job ) {
		var lastPct = 0;
		remember( job );
		function step() {
			return retry(
				function () {
					return stepRequest( job );
				},
				function ( err, wait ) {
					setProgress( lastPct, retryNote( err, wait ) );
				}
			).then( function ( s ) {
				lastPct = s.progress;
				setProgress( s.progress, s.message );
				if ( s.status === 'running' && typeof s.wait_left === 'number' ) {
					showCountdown( s.message, s.wait_left );
				} else {
					stopCountdown();
				}
				if ( s.status === 'running' ) {
					return s.busy ? sleep( 1500 ).then( step ) : step();
				}
				remember( null );
				return s;
			} );
		}
		return step();
	}

	function untilText( info ) {
		return info.untilText || new Date( info.until * 1000 ).toLocaleString();
	}

	/**
	 * After a restore that logged the user out: where to find Undo.
	 */
	function undoLater( info ) {
		if ( ! info ) {
			return '';
		}
		return (
			'<p>' +
			esc( sprintf( /* translators: %s: date and time. */ __( 'Not what you expected? After logging in, you can undo the restore on the DeltaMove screen until %s.', 'deltamove-migration-backup-pushpull' ), untilText( info ) ) ) +
			'</p>'
		);
	}

	function exportDone( s ) {
		setBusy( false );
		if ( s.status === 'error' ) {
			showResult( 'error', '<p><strong>' + esc( __( 'Backup failed.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' + esc( s.message ) + '</p>' + warningsHtml( s.log ) );
			return;
		}
		var r = s.result;
		showResult(
			'success',
			'<p><strong>' + esc( __( 'Backup complete.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' +
				esc( sprintf( /* translators: 1: number of tables, 2: number of files. */ __( '%1$d tables and %2$d files.', 'deltamove-migration-backup-pushpull' ), r.tables, r.files ) ) + '</p>' +
				'<p><a class="button button-primary" href="' + esc( DeltaMove.download + encodeURIComponent( r.name ) ) + '">' +
				esc( sprintf( /* translators: %s: file name. */ __( 'Download %s', 'deltamove-migration-backup-pushpull' ), r.name ) ) + '</a></p>' +
				warningsHtml( s.log )
		);
		return loadList();
	}

	function importDone( s ) {
		setBusy( false );
		if ( s.status === 'error' ) {
			showResult(
				'error',
				'<p><strong>' + esc( __( 'Restore failed.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' + esc( s.message ) + '</p>' + warningsHtml( s.log )
			);
			return;
		}
		if ( s.result && s.result.database === false ) {
			showResult( 'success', '<p><strong>' + esc( __( 'Restore complete.', 'deltamove-migration-backup-pushpull' ) ) + '</strong></p>' + warningsHtml( s.log ) );
			return Promise.all( [ loadList(), loadUndo() ] );
		}
		showResult(
			'success',
			'<p><strong>' + esc( __( 'Restore complete.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' +
				esc( __( 'Log in with the username and password from the site you restored.', 'deltamove-migration-backup-pushpull' ) ) + '</p>' +
				'<p><a class="button button-primary" href="' + esc( DeltaMove.login ) + '">' + esc( __( 'Log in', 'deltamove-migration-backup-pushpull' ) ) + '</a></p>' +
				undoLater( s.result && s.result.undo ) +
				warningsHtml( s.log )
		);
	}

	function startExport() {
		var parts = partsOrWarn();
		if ( busy || ! parts ) {
			return;
		}
		setBusy( true );
		showProgress( isAll( parts ) ? __( 'Creating backup', 'deltamove-migration-backup-pushpull' ) : sprintf( /* translators: %s: list such as Database, Media. */ __( 'Creating backup of %s', 'deltamove-migration-backup-pushpull' ), describeParts( parts ) ) );
		api( 'POST', 'backups', { parts: parts, exclude: $( 'deltamove-exclude' ).value } )
			.then( function ( job ) {
				job.kind = 'export';
				return runJob( job );
			} )
			.then( exportDone )
			.catch( fail );
	}

	/**
	 * Run the checks for a restore, push or pull. Resolves with the checks,
	 * or with null after showing why it can't go ahead.
	 */
	function preflight( path ) {
		setBusy( true );
		return api( 'GET', path ).then(
			function ( c ) {
				setBusy( false );
				if ( c.errors && c.errors.length ) {
					showResult(
						'error',
						'<p><strong>' + esc( __( 'This can\'t go ahead:', 'deltamove-migration-backup-pushpull' ) ) + '</strong></p><ul>' +
							c.errors.map( function ( e ) {
								return '<li>' + esc( e ) + '</li>';
							} ).join( '' ) +
							'</ul>'
					);
					return null;
				}
				return c;
			},
			function ( err ) {
				setBusy( false );
				throw err;
			}
		);
	}

	function warningLines( list ) {
		if ( ! list || ! list.length ) {
			return '';
		}
		return '\n\n' + __( 'Please note:', 'deltamove-migration-backup-pushpull' ) + '\n' + list.map( function ( w ) {
			return '• ' + w;
		} ).join( '\n' );
	}

	function startImport( b ) {
		if ( busy ) {
			return;
		}
		preflight( 'backups/' + encodeURIComponent( b.name ) + '/preflight' )
			.then( function ( c ) {
				if ( c ) {
					confirmImport( b, c );
				}
			} )
			.catch( fail );
	}

	function confirmImport( b, c ) {
		var msg =
			sprintf( /* translators: 1: file name, 2: source site address, 3: this site's address. */ __( 'Restore %1$s from %2$s over %3$s?', 'deltamove-migration-backup-pushpull' ), b.name, b.from, DeltaMove.home ) +
			'\n\n' +
			replacesText( b.parts, DeltaMove.home ) +
			( hasDatabase( b.parts ) ? ' ' + __( 'Afterwards you log in with the username and password from the restored site.', 'deltamove-migration-backup-pushpull' ) : '' ) +
			( DeltaMove.local ? '' : '\n\n' + __( 'This is a live site. Visitors see the restored site as soon as it finishes.', 'deltamove-migration-backup-pushpull' ) ) +
			warningLines( c.warnings ) +
			'\n\n' +
			( c.undo
				? __( 'You can undo this restore for a day. The earlier restore can then no longer be undone.', 'deltamove-migration-backup-pushpull' )
				: __( 'You can undo this restore for a day.', 'deltamove-migration-backup-pushpull' ) );
		if ( ! window.confirm( msg ) ) {
			return;
		}
		setBusy( true );
		showProgress( __( 'Restoring backup', 'deltamove-migration-backup-pushpull' ) );
		api( 'POST', 'backups/' + encodeURIComponent( b.name ) + '/restore' )
			.then( function ( job ) {
				job.kind = 'import';
				return runJob( job );
			} )
			.then( importDone )
			.catch( fail );
	}

	function transferDone( s ) {
		setBusy( false );
		var push = s.result ? s.result.direction === 'push' : false;
		if ( s.status === 'error' && s.resumable ) {
			showResult( 'warning', pausedHtml( s.id, s.direction, s.remote, s.message ) + warningsHtml( s.log ) );
			return;
		}
		if ( s.status === 'error' ) {
			showResult(
				'error',
				'<p><strong>' + esc( __( 'The transfer failed.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' + esc( s.message ) + '</p>' + warningsHtml( s.log )
			);
			return;
		}
		var remote = s.result.remote;
		var viaRemote = s.result.media
			? '<p>' + esc( sprintf( /* translators: %s: site address. */ __( 'Uploads were not copied. Missing images are shown from %s.', 'deltamove-migration-backup-pushpull' ), remote ) ) + '</p>'
			: '';
		var same = s.result.unchanged
			? '<p>' +
			  esc(
					sprintf(
						/* translators: %s: number of files. */
						_n( 'Left out %s file that was already the same on both sites.', 'Left out %s files that were already the same on both sites.', s.result.unchanged, 'deltamove-migration-backup-pushpull' ),
						s.result.unchanged.toLocaleString()
					)
			  ) +
			  '</p>'
			: '';
		var withDb = hasDatabase( s.result.parts );
		var undoThere =
			'<p>' +
			esc( sprintf( /* translators: %s: site address. */ __( 'To put %s back as it was, use Undo on its DeltaMove screen within a day.', 'deltamove-migration-backup-pushpull' ), remote ) ) +
			'</p>';
		if ( push && ! withDb ) {
			showResult(
				'success',
				'<p><strong>' + esc( __( 'Push complete.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' +
					esc( sprintf( /* translators: 1: list such as Database, Media, 2: site address. */ __( 'Sent %1$s to %2$s.', 'deltamove-migration-backup-pushpull' ), describeParts( s.result.parts ), remote ) ) + '</p>' +
					same +
					undoThere +
					warningsHtml( s.log )
			);
			return;
		}
		if ( ! push && ! withDb ) {
			showResult(
				'success',
				'<p><strong>' + esc( __( 'Pull complete.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' +
					esc( sprintf( /* translators: 1: list such as Database, Media, 2: site address. */ __( 'Copied %1$s from %2$s.', 'deltamove-migration-backup-pushpull' ), describeParts( s.result.parts ), remote ) ) + '</p>' +
					same +
					viaRemote +
					warningsHtml( s.log )
			);
			return Promise.all( [ loadList(), loadUndo() ] );
		}
		var partial = ! isAll( s.result.parts || ALL_PARTS );
		if ( push ) {
			showResult(
				'success',
				'<p><strong>' + esc( __( 'Push complete.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' +
					esc(
						partial
							? sprintf( /* translators: 1: list such as Database, Media, 2: site address. */ __( 'Sent %1$s to %2$s. Log in there with this site\'s username and password.', 'deltamove-migration-backup-pushpull' ), describeParts( s.result.parts ), remote )
							: sprintf( /* translators: %s: site address. */ __( '%s is now a copy of this site. Log in there with this site\'s username and password.', 'deltamove-migration-backup-pushpull' ), remote )
					) + '</p>' +
					same +
					'<p><a class="button button-primary" target="_blank" rel="noopener" href="' + esc( remote.replace( /\/+$/, '' ) + '/wp-admin/' ) + '">' +
					esc( sprintf( /* translators: %s: site address. */ __( 'Open %s', 'deltamove-migration-backup-pushpull' ), remote ) ) + '</a></p>' +
					undoThere +
					warningsHtml( s.log )
			);
			return;
		}
		showResult(
			'success',
			'<p><strong>' + esc( __( 'Pull complete.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' +
				esc(
					partial
						? sprintf( /* translators: 1: list such as Database, Media, 2: site address. */ __( 'Copied %1$s from %2$s. Log in with the username and password from that site.', 'deltamove-migration-backup-pushpull' ), describeParts( s.result.parts ), remote )
						: sprintf( /* translators: %s: site address. */ __( 'This site is now a copy of %s. Log in with the username and password from that site.', 'deltamove-migration-backup-pushpull' ), remote )
				) + '</p>' +
				same +
				'<p><a class="button button-primary" href="' + esc( DeltaMove.login ) + '">' + esc( __( 'Log in', 'deltamove-migration-backup-pushpull' ) ) + '</a></p>' +
				viaRemote +
				undoLater( s.result.undo ) +
				warningsHtml( s.log )
		);
	}

	function startTransfer( r, direction ) {
		if ( busy ) {
			return;
		}
		var parts = partsOrWarn();
		if ( ! parts ) {
			return;
		}
		preflight( 'remotes/' + r.id + '/' + direction + '/preflight' )
			.then( function ( c ) {
				if ( c ) {
					confirmTransfer( r, direction, parts, c );
				}
			} )
			.catch( fail );
	}

	function confirmTransfer( r, direction, parts, c ) {
		var live = direction === 'push' ? c.live : ! DeltaMove.local;
		var target = direction === 'push' ? r.url : DeltaMove.home;
		var msg =
			( direction === 'push'
				? sprintf( /* translators: %s: site address. */ __( 'Push this site to %s?', 'deltamove-migration-backup-pushpull' ), r.url )
				: sprintf( /* translators: 1: other site's address, 2: this site's address. */ __( 'Pull %1$s into %2$s?', 'deltamove-migration-backup-pushpull' ), r.url, DeltaMove.home ) ) +
			'\n\n' +
			replacesText( parts, target ) +
			' ' +
			__( 'Each site keeps its own address.', 'deltamove-migration-backup-pushpull' ) +
			( hasDatabase( parts )
				? ' ' +
				  ( direction === 'push'
						? __( 'Afterwards you log in there with this site\'s username and password.', 'deltamove-migration-backup-pushpull' )
						: __( 'Afterwards you log in with the username and password from the other site.', 'deltamove-migration-backup-pushpull' ) )
				: '' ) +
			( live
				? '\n\n' +
				  ( direction === 'push'
						? sprintf( /* translators: %s: site address. */ __( '%s is a live site. Visitors see this site\'s content there as soon as the push finishes.', 'deltamove-migration-backup-pushpull' ), r.url )
						: __( 'This is a live site. Visitors see the pulled site as soon as it finishes.', 'deltamove-migration-backup-pushpull' ) )
				: '' ) +
			warningLines( c.warnings ) +
			'\n\n' +
			( direction === 'push'
				? sprintf( /* translators: %s: site address. */ __( 'You can undo it for a day on the DeltaMove screen of %s.', 'deltamove-migration-backup-pushpull' ), r.url )
				: __( 'You can undo it for a day.', 'deltamove-migration-backup-pushpull' ) );
		if ( ! window.confirm( msg ) ) {
			return;
		}
		setBusy( true );
		showProgress( direction === 'push' ? sprintf( /* translators: %s: site address. */ __( 'Pushing to %s', 'deltamove-migration-backup-pushpull' ), r.url ) : sprintf( /* translators: %s: site address. */ __( 'Pulling from %s', 'deltamove-migration-backup-pushpull' ), r.url ) );
		api( 'POST', 'remotes/' + r.id + '/' + direction, { parts: parts, exclude: $( 'deltamove-exclude' ).value, changed_only: $( 'deltamove-changed-only' ).checked, remote_media: $( 'deltamove-remote-media' ).checked } )
			.then( function ( job ) {
				job.kind = direction;
				job.remote = r.url;
				return runJob( job );
			} )
			.then( transferDone )
			.catch( fail );
	}

	/* ------------------------------------------------- paused transfers */

	function pausedHtml( id, direction, remote, message ) {
		var title =
			direction === 'push'
				? sprintf( /* translators: %s: site address. */ __( 'Push to %s is paused.', 'deltamove-migration-backup-pushpull' ), remote )
				: sprintf( /* translators: %s: site address. */ __( 'Pull from %s is paused.', 'deltamove-migration-backup-pushpull' ), remote );
		return (
			'<div class="deltamove-paused"><p><strong>' + esc( title ) + '</strong> ' + esc( message ) + '</p>' +
			'<p><button type="button" class="button button-primary" data-resume="' + esc( id ) + '" data-direction="' + esc( direction ) + '" data-remote="' + esc( remote ) + '">' +
			esc( __( 'Resume', 'deltamove-migration-backup-pushpull' ) ) + '</button> ' +
			'<button type="button" class="button" data-discard="' + esc( id ) + '" data-remote="' + esc( remote ) + '">' +
			esc( __( 'Clean up', 'deltamove-migration-backup-pushpull' ) ) + '</button></p></div>'
		);
	}

	function resumeTransfer( id, direction, remote ) {
		if ( busy ) {
			return;
		}
		setBusy( true );
		showProgress(
			direction === 'push'
				? sprintf( /* translators: %s: site address. */ __( 'Resuming push to %s', 'deltamove-migration-backup-pushpull' ), remote )
				: sprintf( /* translators: %s: site address. */ __( 'Resuming pull from %s', 'deltamove-migration-backup-pushpull' ), remote )
		);
		api( 'POST', 'jobs/' + id + '/resume' )
			.then( function ( job ) {
				job.kind = direction;
				job.remote = remote;
				return runJob( job );
			} )
			.then( transferDone )
			.catch( fail );
	}

	function discardTransfer( id, remote ) {
		if ( busy ) {
			return;
		}
		var msg = sprintf(
			/* translators: %s: site address. */ __( 'Clean up the unfinished transfer? This deletes its temporary backup files and unfinished database tables on this site and on %s. Neither site\'s content is changed.', 'deltamove-migration-backup-pushpull' ),
			remote
		);
		if ( ! window.confirm( msg ) ) {
			return;
		}
		setBusy( true );
		api( 'POST', 'jobs/' + id + '/discard' )
			.then( function ( r ) {
				setBusy( false );
				showResult( 'success', '<p><strong>' + esc( __( 'Cleaned up.', 'deltamove-migration-backup-pushpull' ) ) + '</strong></p>' + warningsHtml( r.warnings ) );
				return loadList();
			} )
			.catch( fail );
	}

	function loadPaused() {
		return api( 'GET', 'transfers' ).then( function ( list ) {
			if ( ! list.length || busy ) {
				return;
			}
			showResult(
				'warning',
				list
					.map( function ( t ) {
						return pausedHtml(
							t.job,
							t.direction,
							t.remote,
							sprintf( /* translators: %d: percentage. */ __( 'It stopped at %d%% because the connection was lost.', 'deltamove-migration-backup-pushpull' ), t.progress )
						);
					} )
					.join( '' )
			);
		} );
	}

	$( 'deltamove-result' ).addEventListener( 'click', function ( e ) {
		var el = e.target;
		if ( el.hasAttribute( 'data-resume' ) ) {
			resumeTransfer( el.getAttribute( 'data-resume' ), el.getAttribute( 'data-direction' ), el.getAttribute( 'data-remote' ) );
		} else if ( el.hasAttribute( 'data-discard' ) ) {
			discardTransfer( el.getAttribute( 'data-discard' ), el.getAttribute( 'data-remote' ) );
		}
	} );

	var DONE = { export: exportDone, import: importDone, push: transferDone, pull: transferDone };

	function resumeTitle( job ) {
		switch ( job.kind ) {
			case 'import':
				return __( 'Resuming restore', 'deltamove-migration-backup-pushpull' );
			case 'push':
				return sprintf( /* translators: %s: site address. */ __( 'Resuming push to %s', 'deltamove-migration-backup-pushpull' ), job.remote );
			case 'pull':
				return sprintf( /* translators: %s: site address. */ __( 'Resuming pull from %s', 'deltamove-migration-backup-pushpull' ), job.remote );
			default:
				return __( 'Resuming backup', 'deltamove-migration-backup-pushpull' );
		}
	}

	/**
	 * Pick up a job that was running when the page was closed or reloaded.
	 */
	function resume() {
		var job = null;
		try {
			job = JSON.parse( localStorage.getItem( STORE ) || 'null' );
		} catch ( e ) {}
		if ( ! job || ! job.job ) {
			return;
		}
		setBusy( true );
		showProgress( resumeTitle( job ) );
		runJob( job )
			.then( DONE[ job.kind ] || exportDone )
			.catch( function ( err ) {
				remember( null );
				if ( err.code === 'deltamove_no_job' ) {
					setBusy( false );
					$( 'deltamove-progress' ).hidden = true;
					return;
				}
				fail( err );
			} );
	}

	/* ------------------------------------------------------------- upload */

	function randomId() {
		var a = new Uint8Array( 16 );
		crypto.getRandomValues( a );
		return Array.prototype.map.call( a, function ( b ) {
			return ( '0' + b.toString( 16 ) ).slice( -2 );
		} ).join( '' );
	}

	function size( b ) {
		var u = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
		var i = 0;
		while ( b >= 1024 && i < u.length - 1 ) {
			b /= 1024;
			i++;
		}
		return b.toFixed( i ? 1 : 0 ) + ' ' + u[ i ];
	}

	/**
	 * Compress a piece of a backup when the browser can. It gets smaller, and
	 * a firewall that inspects uploads no longer sees PHP or SQL in it.
	 */
	function pack( blob ) {
		if ( ! DeltaMove.deflate || ! window.CompressionStream || ! window.Response || ! blob.stream ) {
			return Promise.resolve( { blob: blob, enc: '' } );
		}
		try {
			return new Response( blob.stream().pipeThrough( new window.CompressionStream( 'deflate-raw' ) ) ).blob().then(
				function ( packed ) {
					return { blob: packed, enc: 'deflate' };
				},
				function () {
					return { blob: blob, enc: '' };
				}
			);
		} catch ( e ) {
			return Promise.resolve( { blob: blob, enc: '' } );
		}
	}

	function upload( file ) {
		if ( busy || ! file ) {
			return;
		}
		if ( ! /\.(deltamove|movekit)$/i.test( file.name ) ) {
			showResult( 'error', '<p>' + esc( __( 'Choose a .deltamove backup file.', 'deltamove-migration-backup-pushpull' ) ) + '</p>' );
			return;
		}
		setBusy( true );
		showProgress( sprintf( /* translators: %s: file name. */ __( 'Uploading %s', 'deltamove-migration-backup-pushpull' ), file.name ) );
		var id = randomId();
		var offset = 0;
		var started = Date.now();
		var piece = CHUNK;

		function next() {
			return retry(
				function () {
					return pack( file.slice( offset, offset + piece ) ).then( function ( packed ) {
						var body = new FormData();
						body.append( 'upload_id', id );
						body.append( 'name', file.name );
						body.append( 'total', file.size );
						body.append( 'offset', offset );
						if ( packed.enc ) {
							body.append( 'enc', packed.enc );
						}
						body.append( 'chunk', packed.blob, 'chunk' );
						return api( 'POST', 'uploads', body );
					} );
				},
				function ( err, wait ) {
					// A web server or firewall in front of WordPress may accept
					// less than PHP does, so try smaller pieces.
					piece = Math.max( 131072, Math.floor( piece / 2 ) );
					setProgress( ( offset / file.size ) * 100, retryNote( err, wait ) );
				}
			).then( function ( d ) {
				offset = d.offset;
				var secs = ( Date.now() - started ) / 1000;
				var msg = sprintf( /* translators: 1: amount sent, 2: total size. */ __( '%1$s of %2$s', 'deltamove-migration-backup-pushpull' ), size( offset ), size( file.size ) );
				if ( secs > 1 ) {
					msg += ' (' + size( offset / secs ) + '/s)';
				}
				setProgress( ( offset / file.size ) * 100, msg );
				return d.done ? d : next();
			} );
		}

		next()
			.then( function ( d ) {
				setBusy( false );
				showResult(
					'success',
					'<p><strong>' + esc( __( 'Upload complete.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' +
						esc( sprintf( /* translators: %s: file name. */ __( '%s is ready to restore.', 'deltamove-migration-backup-pushpull' ), d.name ) ) + '</p>'
				);
				return loadList();
			} )
			.catch( fail );
	}

	/* --------------------------------------------------------------- list */

	function button( label, cls ) {
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = cls;
		b.textContent = label;
		return b;
	}

	/**
	 * Put a small arrow icon in front of a button's label. Push points up
	 * (this site goes out to the other one), pull points down (the other
	 * site comes in). Decorative only: the label and aria-label stay.
	 */
	function addIcon( b, direction ) {
		var ns = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS( ns, 'svg' );
		svg.setAttribute( 'class', 'deltamove-icon' );
		svg.setAttribute( 'viewBox', '0 0 20 20' );
		svg.setAttribute( 'width', '16' );
		svg.setAttribute( 'height', '16' );
		svg.setAttribute( 'aria-hidden', 'true' );
		svg.setAttribute( 'focusable', 'false' );
		var path = document.createElementNS( ns, 'path' );
		path.setAttribute( 'd', direction === 'push' ? 'M10 13V3M5.5 7.5 10 3l4.5 4.5M4 17h12' : 'M10 3v10M5.5 8.5 10 13l4.5-4.5M4 17h12' );
		svg.appendChild( path );
		b.insertBefore( svg, b.firstChild );
		return b;
	}

	function cell( tr, text ) {
		var td = document.createElement( 'td' );
		td.textContent = text;
		tr.appendChild( td );
		return td;
	}

	function renderList( backups ) {
		var body = $( 'deltamove-list' );
		body.innerHTML = '';
		counts.backups = backups.length;
		showIntro();
		if ( ! backups.length ) {
			var empty = document.createElement( 'tr' );
			cell( empty, __( 'No backups yet.', 'deltamove-migration-backup-pushpull' ) ).colSpan = 5;
			body.appendChild( empty );
			return;
		}
		backups.forEach( function ( b ) {
			var tr = document.createElement( 'tr' );
			var name = cell( tr, '' );
			var strong = document.createElement( 'strong' );
			strong.textContent = b.name;
			name.appendChild( strong );
			if ( b.ok && b.parts && ! isAll( b.parts ) ) {
				var partial = document.createElement( 'span' );
				partial.className = 'deltamove-partial';
				partial.textContent = describeParts( b.parts );
				name.appendChild( partial );
			}
			if ( ! b.ok ) {
				var bad = document.createElement( 'span' );
				bad.className = 'deltamove-bad';
				bad.textContent = __( 'Incomplete or damaged', 'deltamove-migration-backup-pushpull' );
				name.appendChild( bad );
			}
			cell( tr, b.from );
			cell( tr, b.sizeText );
			cell( tr, b.date );
			var actions = cell( tr, '' );
			actions.className = 'deltamove-row-actions';
			if ( b.ok ) {
				var dl = document.createElement( 'a' );
				dl.className = 'button';
				dl.href = DeltaMove.download + encodeURIComponent( b.name );
				dl.textContent = __( 'Download', 'deltamove-migration-backup-pushpull' );
				dl.setAttribute( 'aria-label', sprintf( /* translators: %s: file name. */ __( 'Download %s', 'deltamove-migration-backup-pushpull' ), b.name ) );
				var copy = button( __( 'Copy link', 'deltamove-migration-backup-pushpull' ), 'button deltamove-copy-link' );
				copy.setAttribute( 'aria-label', sprintf( /* translators: %s: file name. */ __( 'Copy a temporary download link for %s', 'deltamove-migration-backup-pushpull' ), b.name ) );
				copy.onclick = function () {
					copyLink( b );
				};
				var restore = button( __( 'Restore', 'deltamove-migration-backup-pushpull' ), 'button deltamove-restore' );
				restore.setAttribute( 'aria-label', sprintf( /* translators: %s: file name. */ __( 'Restore %s', 'deltamove-migration-backup-pushpull' ), b.name ) );
				restore.onclick = function () {
					startImport( b );
				};
				dl.onclick = function ( e ) {
					if ( window.showSaveFilePicker ) {
						e.preventDefault();
						saveInPieces( b );
					}
				};
				actions.appendChild( dl );
				actions.appendChild( document.createTextNode( ' ' ) );
				actions.appendChild( copy );
				actions.appendChild( document.createTextNode( ' ' ) );
				actions.appendChild( restore );
			}
			var del = button( __( 'Delete', 'deltamove-migration-backup-pushpull' ), 'button-link deltamove-delete' );
			del.setAttribute( 'aria-label', sprintf( /* translators: %s: file name. */ __( 'Delete %s', 'deltamove-migration-backup-pushpull' ), b.name ) );
			del.onclick = function () {
				if ( busy || ! window.confirm( sprintf( /* translators: %s: file name. */ __( 'Delete %s? This cannot be undone.', 'deltamove-migration-backup-pushpull' ), b.name ) ) ) {
					return;
				}
				api( 'DELETE', 'backups/' + encodeURIComponent( b.name ) ).then( loadList ).catch( fail );
			};
			actions.appendChild( del );
			tr.setAttribute( 'data-name', b.name );
			body.appendChild( tr );
		} );
		setBusy( busy );
	}

	var PIECE = 16 * 1024 * 1024;

	function pause( ms ) {
		return new Promise( function ( resolve ) {
			window.setTimeout( resolve, ms );
		} );
	}

	// One piece of a backup, retried because a host may drop a connection.
	function fetchPiece( url, from, to, tries ) {
		return fetch( url, { headers: { Range: 'bytes=' + from + '-' + to } } )
			.then( function ( res ) {
				if ( res.status !== 206 ) {
					throw new Error( sprintf( /* translators: %d: HTTP status code. */ __( 'The server answered %d instead of the file.', 'deltamove-migration-backup-pushpull' ), res.status ) );
				}
				return res.arrayBuffer();
			} )
			.then( function ( buf ) {
				if ( buf.byteLength !== to - from + 1 ) {
					throw new Error( __( 'The server stopped sending the file part way.', 'deltamove-migration-backup-pushpull' ) );
				}
				return buf;
			} )
			.catch( function ( e ) {
				if ( tries <= 1 ) {
					throw e;
				}
				return pause( 2000 ).then( function () {
					return fetchPiece( url, from, to, tries - 1 );
				} );
			} );
	}

	/**
	 * Download a backup in small pieces straight into a file, then check the
	 * size. One long request can be cut short by a host without any error, so
	 * the browser would call a partial file finished. Browsers without the
	 * save-file picker use the normal link instead.
	 */
	function saveInPieces( b ) {
		var writer;
		window.showSaveFilePicker( { suggestedName: b.name } )
			.then( function ( handle ) {
				return handle.createWritable();
			} )
			.then( function ( w ) {
				writer = w;
				return api( 'POST', 'backups/' + encodeURIComponent( b.name ) + '/link' );
			} )
			.then( function ( link ) {
				var pump = function ( from ) {
					if ( from >= b.size ) {
						return writer.close();
					}
					showResult(
						'info',
						'<p>' + esc( sprintf( /* translators: 1: percent, 2: file name. */ __( 'Downloading %2$s: %1$d%%. Keep this page open.', 'deltamove-migration-backup-pushpull' ), Math.floor( ( from / b.size ) * 100 ), b.name ) ) + '</p>'
					);
					var to = Math.min( from + PIECE, b.size ) - 1;
					return fetchPiece( link.url, from, to, 4 ).then( function ( buf ) {
						return writer.write( buf ).then( function () {
							return pump( to + 1 );
						} );
					} );
				};
				return pump( 0 );
			} )
			.then( function () {
				showResult( 'success', '<p>' + esc( sprintf( /* translators: %s: file name. */ __( 'Downloaded %s and checked that every byte arrived.', 'deltamove-migration-backup-pushpull' ), b.name ) ) + '</p>' );
			} )
			.catch( function ( e ) {
				if ( writer ) {
					writer.abort().catch( function () {} );
				}
				if ( e && e.name === 'AbortError' ) {
					return;
				}
				showResult( 'error', '<p><strong>' + esc( __( 'Download failed.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' + esc( ( e && e.message ) || '' ) + ' ' + esc( __( 'You can also copy the file from wp-content/uploads/deltamove-migration-backup-pushpull with SFTP or your host\'s file manager.', 'deltamove-migration-backup-pushpull' ) ) + '</p>' );
			} );
	}

	// A link for download managers (Folx, curl, a phone), which have no login.
	function copyLink( b ) {
		api( 'POST', 'backups/' + encodeURIComponent( b.name ) + '/link' )
			.then( function ( r ) {
				var minutes = Math.max( 1, Math.round( ( r.expires * 1000 - Date.now() ) / 60000 ) );
				var note = sprintf(
					/* translators: %d: number of minutes. */
					_n( 'Link copied. It works without logging in for %d minute, so share it only with yourself.', 'Link copied. It works without logging in for %d minutes, so share it only with yourself.', minutes, 'deltamove-migration-backup-pushpull' ),
					minutes
				);
				var done = function () {
					showResult( 'success', '<p>' + esc( note ) + '</p>' );
				};
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					return navigator.clipboard.writeText( r.url ).then( done, function () {
						window.prompt( __( 'Copy this download link:', 'deltamove-migration-backup-pushpull' ), r.url );
					} );
				}
				window.prompt( __( 'Copy this download link:', 'deltamove-migration-backup-pushpull' ), r.url );
			} )
			.catch( fail );
	}

	function loadList() {
		return api( 'GET', 'backups' ).then( renderList );
	}

	/* -------------------------------------------------------------- intro */

	var counts = { backups: null, remotes: null };

	// A short how-to until the first backup or connection.
	function showIntro() {
		$( 'deltamove-intro' ).hidden = ! ( counts.backups === 0 && counts.remotes === 0 );
	}

	/* --------------------------------------------------------------- undo */

	function renderUndo( info ) {
		var box = $( 'deltamove-undo' );
		if ( ! info ) {
			box.hidden = true;
			box.innerHTML = '';
			return;
		}
		box.innerHTML =
			'<p><strong>' +
			esc( sprintf( /* translators: %s: date and time. */ __( 'The last restore can be undone until %s.', 'deltamove-migration-backup-pushpull' ), untilText( info ) ) ) +
			'</strong> ' +
			esc( sprintf( /* translators: %s: site address. */ __( 'It replaced this site with a copy of %s. Undo puts back what this site had before.', 'deltamove-migration-backup-pushpull' ), info.from ) ) +
			'</p><p><button type="button" class="button button-primary" data-undo>' +
			esc( __( 'Undo restore', 'deltamove-migration-backup-pushpull' ) ) +
			'</button> <button type="button" class="button" data-keep>' +
			esc( __( 'Keep the restore', 'deltamove-migration-backup-pushpull' ) ) +
			'</button></p>';
		box.hidden = false;
		box.setAttribute( 'data-from', info.from );
		setBusy( busy );
	}

	function loadUndo() {
		return api( 'GET', 'undo' ).then( renderUndo );
	}

	function runUndo() {
		var from = $( 'deltamove-undo' ).getAttribute( 'data-from' );
		if (
			busy ||
			! window.confirm(
				sprintf( /* translators: %s: site address. */ __( 'Undo the restore of %s? This puts back the database and files this site had before it, and removes the files the restore added.', 'deltamove-migration-backup-pushpull' ), from )
			)
		) {
			return;
		}
		setBusy( true );
		showProgress( __( 'Undoing the restore', 'deltamove-migration-backup-pushpull' ) );
		api( 'POST', 'undo' )
			.then( function ( r ) {
				setBusy( false );
				renderUndo( null );
				var html = '<p><strong>' + esc( __( 'The restore was undone.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ';
				if ( r.tables ) {
					html +=
						esc( __( 'Log in with the username and password this site had before the restore.', 'deltamove-migration-backup-pushpull' ) ) +
						'</p><p><a class="button button-primary" href="' + esc( DeltaMove.login ) + '">' + esc( __( 'Log in', 'deltamove-migration-backup-pushpull' ) ) + '</a>';
				}
				html += '</p>';
				if ( r.failed ) {
					html +=
						'<p>' +
						esc( sprintf( /* translators: %d: number of files. */ _n( '%d file could not be put back. Check the folder permissions in wp-content. The original is kept in an "unrestored-" folder inside uploads/deltamove-migration-backup-pushpull.', '%d files could not be put back. Check the folder permissions in wp-content. The originals are kept in an "unrestored-" folder inside uploads/deltamove-migration-backup-pushpull.', r.failed, 'deltamove-migration-backup-pushpull' ), r.failed ) ) +
						'</p>';
				}
				showResult( r.failed ? 'warning' : 'success', html );
				if ( ! r.tables ) {
					return loadList();
				}
			} )
			.catch( fail );
	}

	function keepRestore() {
		if ( busy || ! window.confirm( __( 'Keep the restored site? The copy of what it replaced is deleted, and the restore can no longer be undone.', 'deltamove-migration-backup-pushpull' ) ) ) {
			return;
		}
		api( 'DELETE', 'undo' )
			.then( function () {
				renderUndo( null );
				announce( __( 'The restore was kept.', 'deltamove-migration-backup-pushpull' ) );
			} )
			.catch( fail );
	}

	$( 'deltamove-undo' ).addEventListener( 'click', function ( e ) {
		if ( e.target.hasAttribute( 'data-undo' ) ) {
			runUndo();
		} else if ( e.target.hasAttribute( 'data-keep' ) ) {
			keepRestore();
		}
	} );

	/* ------------------------------------------------------- push and pull */

	function renderRemotes( remotes ) {
		var body = $( 'deltamove-remotes' );
		body.innerHTML = '';
		counts.remotes = remotes.length;
		showIntro();
		if ( ! remotes.length ) {
			var empty = document.createElement( 'tr' );
			cell( empty, __( 'No connected sites yet. Paste a key above to connect one.', 'deltamove-migration-backup-pushpull' ) ).colSpan = 3;
			body.appendChild( empty );
			return;
		}
		remotes.forEach( function ( r ) {
			var tr = document.createElement( 'tr' );
			var name = cell( tr, '' );
			var strong = document.createElement( 'strong' );
			strong.textContent = r.url;
			name.appendChild( strong );
			cell( tr, r.addedText );
			var actions = cell( tr, '' );
			actions.className = 'deltamove-row-actions';
			var pull = addIcon( button( __( 'Pull', 'deltamove-migration-backup-pushpull' ), 'button deltamove-pull' ), 'pull' );
			pull.title = sprintf( /* translators: %s: site address. */ __( 'Replace this site with %s', 'deltamove-migration-backup-pushpull' ), r.url );
			pull.setAttribute( 'aria-label', pull.title );
			pull.onclick = function () {
				startTransfer( r, 'pull' );
			};
			var push = addIcon( button( __( 'Push', 'deltamove-migration-backup-pushpull' ), 'button deltamove-push' ), 'push' );
			push.title = sprintf( /* translators: %s: site address. */ __( 'Replace %s with this site', 'deltamove-migration-backup-pushpull' ), r.url );
			push.setAttribute( 'aria-label', push.title );
			push.onclick = function () {
				startTransfer( r, 'push' );
			};
			var del = button( __( 'Disconnect', 'deltamove-migration-backup-pushpull' ), 'button-link deltamove-delete' );
			del.setAttribute( 'aria-label', sprintf( /* translators: %s: site address. */ __( 'Disconnect %s', 'deltamove-migration-backup-pushpull' ), r.url ) );
			del.onclick = function () {
				if ( busy || ! window.confirm( sprintf( /* translators: %s: site address. */ __( 'Disconnect %s? You can connect it again with its key.', 'deltamove-migration-backup-pushpull' ), r.url ) ) ) {
					return;
				}
				api( 'DELETE', 'remotes/' + r.id ).then( renderRemotes ).catch( fail );
			};
			actions.appendChild( pull );
			actions.appendChild( document.createTextNode( ' ' ) );
			actions.appendChild( push );
			actions.appendChild( del );
			tr.setAttribute( 'data-remote', r.url );
			body.appendChild( tr );
		} );
		setBusy( busy );
	}

	function loadRemotes() {
		return api( 'GET', 'remotes' ).then( renderRemotes );
	}

	function connect( e ) {
		e.preventDefault();
		var input = $( 'deltamove-connect-key' );
		var key = input.value.trim();
		if ( busy || ! key ) {
			return;
		}
		setBusy( true );
		$( 'deltamove-result' ).hidden = true;
		api( 'POST', 'remotes', { key: key } )
			.then( function ( list ) {
				setBusy( false );
				input.value = '';
				renderRemotes( list );
				showResult( 'success', '<p>' + esc( __( 'Connected. You can now push to or pull from that site.', 'deltamove-migration-backup-pushpull' ) ) + '</p>' );
			} )
			.catch( function ( err ) {
				setBusy( false );
				showResult( 'error', '<p><strong>' + esc( __( 'Could not connect.', 'deltamove-migration-backup-pushpull' ) ) + '</strong> ' + esc( err.message ) + '</p>' );
			} );
	}

	function setKey( data ) {
		$( 'deltamove-key' ).value = data.key;
	}

	function copyKey() {
		var input = $( 'deltamove-key' );
		var done = function () {
			$( 'deltamove-key-copy' ).textContent = __( 'Copied', 'deltamove-migration-backup-pushpull' );
			setTimeout( function () {
				$( 'deltamove-key-copy' ).textContent = __( 'Copy', 'deltamove-migration-backup-pushpull' );
			}, 2000 );
		};
		var fallback = function () {
			var type = input.type;
			input.type = 'text';
			input.select();
			document.execCommand( 'copy' );
			input.type = type;
			input.setSelectionRange( 0, 0 );
			done();
		};
		// The Clipboard API only works on https or localhost; local sites are often plain http.
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( input.value ).then( done, fallback );
			return;
		}
		fallback();
	}

	function toggleKey() {
		var input = $( 'deltamove-key' );
		var show = input.type === 'password';
		input.type = show ? 'text' : 'password';
		$( 'deltamove-key-show' ).textContent = show ? __( 'Hide', 'deltamove-migration-backup-pushpull' ) : __( 'Show', 'deltamove-migration-backup-pushpull' );
	}

	function regenerateKey() {
		if ( busy || ! window.confirm( __( 'Create a new key? Sites connected with the current key stop working until you paste the new key into them.', 'deltamove-migration-backup-pushpull' ) ) ) {
			return;
		}
		api( 'POST', 'connection/regenerate' )
			.then( function ( data ) {
				setKey( data );
				showResult( 'success', '<p>' + esc( __( 'New key created. Paste it into the sites that connect to this one.', 'deltamove-migration-backup-pushpull' ) ) + '</p>' );
			} )
			.catch( fail );
	}

	function restoreParts() {
		var saved = null;
		try {
			saved = JSON.parse( localStorage.getItem( PARTS_KEY ) || 'null' );
		} catch ( e ) {}
		if ( Array.isArray( saved ) && saved.length ) {
			document.querySelectorAll( '#deltamove-parts input' ).forEach( function ( el ) {
				el.checked = saved.indexOf( el.value ) !== -1;
			} );
		}
	}

	// Name the parts on the backup button when not everything is included.
	function exportLabel() {
		var parts = selectedParts();
		$( 'deltamove-export' ).textContent =
			isAll( parts ) || ! parts.length
				? __( 'Create backup', 'deltamove-migration-backup-pushpull' )
				: sprintf( /* translators: %s: list such as Database, Media. */ __( 'Back up %s', 'deltamove-migration-backup-pushpull' ), describeParts( parts ) );
	}

	$( 'deltamove-parts' ).addEventListener( 'change', function () {
		exportLabel();
		try {
			localStorage.setItem( PARTS_KEY, JSON.stringify( selectedParts() ) );
		} catch ( e ) {}
	} );
	$( 'deltamove-select-all' ).addEventListener( 'click', function () {
		document.querySelectorAll( '#deltamove-parts input' ).forEach( function ( el ) {
			el.checked = true;
		} );
		$( 'deltamove-parts' ).dispatchEvent( new Event( 'change' ) );
	} );
	restoreParts();
	exportLabel();
	$( 'deltamove-connect' ).addEventListener( 'submit', connect );
	$( 'deltamove-key-show' ).addEventListener( 'click', toggleKey );
	$( 'deltamove-key-copy' ).addEventListener( 'click', copyKey );
	$( 'deltamove-key-regenerate' ).addEventListener( 'click', regenerateKey );
	$( 'deltamove-export' ).addEventListener( 'click', startExport );
	$( 'deltamove-choose' ).addEventListener( 'click', function () {
		$( 'deltamove-file' ).click();
	} );
	$( 'deltamove-file' ).addEventListener( 'change', function ( e ) {
		upload( e.target.files[ 0 ] );
		e.target.value = '';
	} );
	loadList().catch( fail );
	loadRemotes().catch( fail );
	loadPaused().catch( fail );
	if ( $( 'deltamove-media-stop' ) ) {
		$( 'deltamove-media-stop' ).addEventListener( 'click', function () {
			api( 'DELETE', 'media-source' )
				.then( function () {
					$( 'deltamove-media-note' ).hidden = true;
				} )
				.catch( fail );
		} );
	}
	loadUndo().catch( fail );
	api( 'GET', 'connection' ).then( setKey ).catch( fail );
	resume();
} )();
