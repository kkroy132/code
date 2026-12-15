/* Shop CV Builder – editor. Plain JavaScript; the form is built from window.SCB.data. */
( function () {
	'use strict';

	var C = window.SCB;
	if ( ! C ) { return; }

	var state = C.data;
	var meta = { id: C.id, price: C.price, paid: !! C.paid, notes: C.notes || '' };
	var exportsUrls = C.exports;
	var dirty = false;
	var previewTimer = null;
	var previewSeq = 0;
	var photoThumb = C.photoUrl || '';
	var importMsg = { text: '', kind: '' };
	var importEl = null;

	var $ = function ( sel, root ) { return ( root || document ).querySelector( sel ); };

	/* ---------- tiny DOM helper ---------- */
	function el( tag, attrs ) {
		var node = document.createElement( tag );
		attrs = attrs || {};
		Object.keys( attrs ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) { return; }
			if ( k === 'class' ) { node.className = v; }
			else if ( k === 'text' ) { node.textContent = v; }
			else if ( k.slice( 0, 2 ) === 'on' && typeof v === 'function' ) { node.addEventListener( k.slice( 2 ), v ); }
			else { node.setAttribute( k, v === true ? '' : v ); }
		} );
		for ( var i = 2; i < arguments.length; i++ ) {
			var kid = arguments[ i ];
			if ( kid === null || kid === undefined ) { continue; }
			node.appendChild( typeof kid === 'string' ? document.createTextNode( kid ) : kid );
		}
		return node;
	}

	/* ---------- status / dirty ---------- */
	var statusEl = $( '#scb-status' );
	function status( text, kind ) {
		statusEl.textContent = text || '';
		statusEl.className = 'scb-status' + ( kind ? ' is-' + kind : '' );
	}
	function changed() {
		dirty = true;
		status( 'Unsaved changes', 'dirty' );
		updateTitle();
		schedulePreview();
	}
	function updateTitle() {
		$( '#scb-title' ).textContent = state.personal.full_name || ( meta.id ? 'CV' : 'New CV' );
	}
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) { e.preventDefault(); e.returnValue = ''; }
	} );

	/* ---------- form pieces ---------- */
	function field( label, obj, key, opts ) {
		opts = opts || {};
		var control;
		if ( opts.type === 'textarea' ) {
			control = el( 'textarea', { rows: opts.rows || 3, placeholder: opts.placeholder || '' } );
		} else {
			control = el( 'input', { type: opts.type || 'text', placeholder: opts.placeholder || '', list: opts.list || null } );
		}
		control.value = obj[ key ] || '';
		control.addEventListener( 'input', function () {
			obj[ key ] = control.value;
			if ( opts.onInput ) { opts.onInput(); }
			changed();
		} );
		return el( 'label', { class: 'scb-field' + ( opts.wide ? ' is-wide' : '' ) },
			el( 'span', { text: label } ), control, opts.hint ? el( 'small', { text: opts.hint } ) : null );
	}

	function select( label, obj, key, options ) {
		var s = el( 'select' );
		Object.keys( options ).forEach( function ( v ) {
			var o = el( 'option', { value: v, text: options[ v ] } );
			if ( obj[ key ] === v ) { o.selected = true; }
			s.appendChild( o );
		} );
		s.addEventListener( 'change', function () { obj[ key ] = s.value; changed(); } );
		return el( 'label', { class: 'scb-field' }, el( 'span', { text: label } ), s );
	}

	function section( title, body, open, hint ) {
		var d = el( 'details', { class: 'scb-section', open: open ? true : null },
			el( 'summary', {}, el( 'span', { text: title } ), hint ? el( 'em', { text: hint } ) : null ),
			el( 'div', { class: 'scb-section-body' } ) );
		[].concat( body ).forEach( function ( n ) { if ( n ) { $( '.scb-section-body', d ).appendChild( n ); } } );
		return d;
	}

	function grid() {
		var g = el( 'div', { class: 'scb-grid' } );
		for ( var i = 0; i < arguments.length; i++ ) { if ( arguments[ i ] ) { g.appendChild( arguments[ i ] ); } }
		return g;
	}

	/* A list of cards (jobs, schools, languages…). */
	function repeater( listKey, blank, titleFn, build, addLabel ) {
		var box = el( 'div', { class: 'scb-repeater' } );
		function render() {
			box.textContent = '';
			state[ listKey ].forEach( function ( item, i ) {
				var head = el( 'strong', { text: titleFn( item ) || 'New entry' } );
				var card = el( 'div', { class: 'scb-card-item' },
					el( 'div', { class: 'scb-card-head' }, head,
						el( 'span', { class: 'scb-card-tools' },
							el( 'button', { type: 'button', title: 'Move up', text: '↑', disabled: i === 0 ? true : null, onclick: function () { move( i, -1 ); } } ),
							el( 'button', { type: 'button', title: 'Move down', text: '↓', disabled: i === state[ listKey ].length - 1 ? true : null, onclick: function () { move( i, 1 ); } } ),
							el( 'button', { type: 'button', title: 'Remove', text: '✕', class: 'is-del', onclick: function () { state[ listKey ].splice( i, 1 ); render(); changed(); } } ) ) ),
					build( item, function () { head.textContent = titleFn( item ) || 'New entry'; } ) );
				box.appendChild( card );
			} );
			box.appendChild( el( 'button', { type: 'button', class: 'button scb-add', text: '+ ' + addLabel, onclick: function () {
				state[ listKey ].push( JSON.parse( JSON.stringify( blank ) ) );
				render(); changed();
				var last = box.querySelectorAll( '.scb-card-item' ); if ( last.length ) { var inp = last[ last.length - 1 ].querySelector( 'input' ); if ( inp ) { inp.focus(); } }
			} } ) );
		}
		function move( i, dir ) {
			var a = state[ listKey ], j = i + dir;
			if ( j < 0 || j >= a.length ) { return; }
			var t = a[ i ]; a[ i ] = a[ j ]; a[ j ] = t;
			render(); changed();
		}
		render();
		return box;
	}

	/* Skills as removable tags. */
	function skillsInput() {
		var wrap = el( 'div', { class: 'scb-tags' } );
		var input = el( 'input', { type: 'text', placeholder: 'Type a skill, press Enter' } );
		function render() {
			wrap.textContent = '';
			state.skills.forEach( function ( s, i ) {
				wrap.appendChild( el( 'span', { class: 'scb-tag' }, s,
					el( 'button', { type: 'button', title: 'Remove', text: '×', onclick: function () { state.skills.splice( i, 1 ); render(); changed(); } } ) ) );
			} );
			wrap.appendChild( input );
		}
		function add() {
			input.value.split( ',' ).forEach( function ( part ) {
				var v = part.trim();
				if ( v && state.skills.indexOf( v ) === -1 && state.skills.length < 60 ) { state.skills.push( v ); }
			} );
			input.value = '';
			render(); changed();
			input.focus();
		}
		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' || e.key === ',' ) { e.preventDefault(); if ( input.value.trim() ) { add(); } }
			else if ( e.key === 'Backspace' && ! input.value && state.skills.length ) { state.skills.pop(); render(); changed(); input.focus(); }
		} );
		input.addEventListener( 'blur', function () { if ( input.value.trim() ) { add(); } } );
		render();
		return wrap;
	}

	/* ---------- photo ---------- */
	function photoBox() {
		var img = el( 'img', { alt: '' } );
		var file = el( 'input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', hidden: true } );
		var msg = el( 'small', { class: 'scb-msg' } );
		var removeBtn = el( 'button', { type: 'button', class: 'button-link is-del', text: 'Remove photo', onclick: function () {
			state.personal.photo = ''; photoThumb = ''; refresh(); changed();
		} } );
		function refresh() {
			var has = !! state.personal.photo && !! photoThumb;
			img.style.display = has ? '' : 'none';
			if ( has ) { img.src = photoThumb; }
			removeBtn.style.display = has ? '' : 'none';
		}
		file.addEventListener( 'change', function () {
			if ( ! file.files.length ) { return; }
			var fd = new FormData();
			fd.append( 'action', 'scb_photo' ); fd.append( 'nonce', C.nonce ); fd.append( 'photo', file.files[ 0 ] );
			msg.textContent = 'Uploading…';
			post( fd ).then( function ( r ) {
				state.personal.photo = r.photo; photoThumb = r.thumb; msg.textContent = '';
				refresh(); changed();
			} ).catch( function ( e ) { msg.textContent = e.message; } );
			file.value = '';
		} );
		refresh();
		return el( 'div', { class: 'scb-photo' }, img,
			el( 'div', {}, el( 'button', { type: 'button', class: 'button', text: 'Upload photo', onclick: function () { file.click(); } } ), file, removeBtn, msg ) );
	}

	/* ---------- design ---------- */
	function designBox() {
		var g = state.design;
		var tpl = el( 'div', { class: 'scb-templates' } );
		Object.keys( C.templates ).forEach( function ( slug ) {
			tpl.appendChild( el( 'button', { type: 'button', class: 'scb-tpl' + ( g.template === slug ? ' is-active' : '' ), text: C.templates[ slug ], onclick: function ( e ) {
				g.template = slug;
				[].forEach.call( tpl.children, function ( b ) { b.classList.remove( 'is-active' ); } );
				e.currentTarget.classList.add( 'is-active' );
				changed();
			} } ) );
		} );

		var color = el( 'input', { type: 'text', value: g.accent, 'data-default-color': '#2563eb' } );
		var photoToggle = el( 'label', { class: 'scb-check' }, el( 'input', { type: 'checkbox', checked: g.show_photo ? true : null, onchange: function ( e ) { g.show_photo = e.target.checked; changed(); } } ), ' Show photo' );

		var wrap = el( 'div', {},
			el( 'div', { class: 'scb-label', text: 'Template' } ), tpl,
			grid(
				el( 'label', { class: 'scb-field' }, el( 'span', { text: 'Accent colour' } ), color ),
				select( 'Font', g, 'font', { sans: 'Sans-serif (Lato)', serif: 'Serif (PT Serif)' } ),
				select( 'Text size', g, 'size', { small: 'Small (fits more)', normal: 'Normal', large: 'Large' } ),
				select( 'Photo shape', g, 'shape', { circle: 'Circle', rounded: 'Rounded', square: 'Square' } )
			), photoToggle );

		if ( window.jQuery && window.jQuery.fn.wpColorPicker ) {
			window.jQuery( color ).wpColorPicker( {
				palettes: [ '#2563eb', '#0f766e', '#15803d', '#b45309', '#be123c', '#7c3aed', '#0e7490', '#1f2937' ],
				change: function ( ev, ui ) { g.accent = ui.color.toString(); changed(); },
				clear: function () { g.accent = '#2563eb'; changed(); }
			} );
		}
		return wrap;
	}

	/* ---------- import ---------- */
	function importBox() {
		var file = el( 'input', { type: 'file', accept: 'application/pdf,image/jpeg,image/png,image/webp', hidden: true } );
		var msg = el( 'div', { class: 'scb-import-msg' } );
		var drop = el( 'div', { class: 'scb-drop', tabindex: '0', role: 'button' },
			el( 'strong', { text: 'Import an old CV' } ),
			el( 'span', { text: 'Drop a photo, scan or PDF here, or click to choose. The details are filled in for you to check and edit.' } ) );

		// The form is rebuilt after an import, so the message lives outside the DOM.
		function paint() { if ( importEl ) { importEl.textContent = importMsg.text; importEl.className = 'scb-import-msg' + ( importMsg.kind ? ' is-' + importMsg.kind : '' ); } }
		function setMsg( text, kind ) { importMsg = { text: text || '', kind: kind || '' }; paint(); }
		importEl = msg;
		paint();

		function hasContent() {
			var p = state.personal;
			return !! ( p.full_name || state.summary || state.experience.length || state.education.length || state.skills.length );
		}
		function run( f ) {
			if ( ! C.hasKey ) {
				setMsg( 'Add your OpenRouter API key in CV Builder → Settings to use this.', 'err' );
				return;
			}
			if ( hasContent() && ! window.confirm( 'Replace the details on this screen with the ones read from the file? (Your design choices and photo are kept.)' ) ) { return; }
			var fd = new FormData();
			fd.append( 'action', 'scb_import' ); fd.append( 'nonce', C.nonce ); fd.append( 'cv_file', f );
			drop.classList.add( 'is-busy' );
			setMsg( 'Reading the CV… this can take up to a minute.', 'busy' );
			post( fd ).then( function ( r ) {
				var d = r.data, photo = state.personal.photo;
				state.personal = Object.assign( {}, state.personal, d.personal, { photo: photo } );
				[ 'summary', 'references', 'experience', 'education', 'skills', 'languages', 'certifications' ].forEach( function ( k ) { state[ k ] = d[ k ]; } );
				buildForm();
				changed();
				setMsg( 'Done. Please check every detail against the original before saving.', 'ok' );
			} ).catch( function ( e ) { setMsg( e.message, 'err' ); } ).then( function () { drop.classList.remove( 'is-busy' ); } );
		}
		file.addEventListener( 'change', function () { if ( file.files.length ) { run( file.files[ 0 ] ); } file.value = ''; } );
		drop.addEventListener( 'click', function () { file.click(); } );
		drop.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' || e.key === ' ' ) { e.preventDefault(); file.click(); } } );
		[ 'dragenter', 'dragover' ].forEach( function ( n ) { drop.addEventListener( n, function ( e ) { e.preventDefault(); drop.classList.add( 'is-over' ); } ); } );
		[ 'dragleave', 'drop' ].forEach( function ( n ) { drop.addEventListener( n, function ( e ) { e.preventDefault(); drop.classList.remove( 'is-over' ); } ); } );
		drop.addEventListener( 'drop', function ( e ) { if ( e.dataTransfer.files.length ) { run( e.dataTransfer.files[ 0 ] ); } } );
		return el( 'div', { class: 'scb-import' }, drop, file, msg );
	}

	/* ---------- the whole form ---------- */
	var formEl = $( '#scb-form' );

	function buildForm() {
		var p = state.personal;
		formEl.textContent = '';
		formEl.appendChild( importBox() );

		formEl.appendChild( section( 'Design', designBox(), true ) );

		formEl.appendChild( section( 'Personal details', [
			photoBox(),
			grid(
				field( 'Full name', p, 'full_name', { onInput: updateTitle } ),
				field( 'Job title / headline', p, 'title', { placeholder: 'e.g. Accountant' } ),
				field( 'Email', p, 'email', { type: 'email' } ),
				field( 'Phone', p, 'phone' ),
				field( 'Address', p, 'address', { wide: true } ),
				field( 'Website', p, 'website' ),
				field( 'LinkedIn', p, 'linkedin' ),
				field( 'Date of birth', p, 'dob', { hint: 'Optional' } ),
				field( 'Nationality', p, 'nationality', { hint: 'Optional' } )
			)
		], true ) );

		formEl.appendChild( section( 'Profile summary', field( 'A few lines about the person', state, 'summary', { type: 'textarea', rows: 4, wide: true } ), true ) );

		formEl.appendChild( section( 'Experience', repeater( 'experience',
			{ role: '', company: '', location: '', start: '', end: '', description: '' },
			function ( i ) { return [ i.role, i.company ].filter( Boolean ).join( ' – ' ); },
			function ( item, upd ) {
				return grid(
					field( 'Job title', item, 'role', { onInput: upd } ),
					field( 'Company', item, 'company', { onInput: upd } ),
					field( 'Location', item, 'location' ),
					grid( field( 'From', item, 'start', { placeholder: 'Jan 2020' } ), field( 'To', item, 'end', { placeholder: 'Present' } ) ),
					field( 'What they did (one point per line)', item, 'description', { type: 'textarea', rows: 4, wide: true } )
				);
			}, 'Add job' ), true ) );

		formEl.appendChild( section( 'Education', repeater( 'education',
			{ degree: '', institution: '', location: '', start: '', end: '', details: '' },
			function ( i ) { return [ i.degree, i.institution ].filter( Boolean ).join( ' – ' ); },
			function ( item, upd ) {
				return grid(
					field( 'Degree / exam', item, 'degree', { onInput: upd } ),
					field( 'School / university', item, 'institution', { onInput: upd } ),
					field( 'Location', item, 'location' ),
					grid( field( 'From', item, 'start' ), field( 'To', item, 'end' ) ),
					field( 'Result, major, notes (optional)', item, 'details', { type: 'textarea', rows: 2, wide: true } )
				);
			}, 'Add education' ), true ) );

		formEl.appendChild( section( 'Skills', skillsInput(), true, 'Enter or comma adds a skill' ) );

		var dl = el( 'datalist', { id: 'scb-levels' } );
		[ 'Native', 'Fluent', 'Advanced', 'Intermediate', 'Basic' ].forEach( function ( l ) { dl.appendChild( el( 'option', { value: l } ) ); } );
		formEl.appendChild( section( 'Languages', [ dl, repeater( 'languages', { name: '', level: '' },
			function ( i ) { return [ i.name, i.level ].filter( Boolean ).join( ' – ' ); },
			function ( item, upd ) {
				return grid( field( 'Language', item, 'name', { onInput: upd } ), field( 'Level', item, 'level', { list: 'scb-levels', onInput: upd } ) );
			}, 'Add language' ) ], false ) );

		formEl.appendChild( section( 'Certifications & training', repeater( 'certifications', { name: '', issuer: '', year: '' },
			function ( i ) { return i.name; },
			function ( item, upd ) {
				return grid( field( 'Name', item, 'name', { onInput: upd } ), field( 'Issued by', item, 'issuer' ), field( 'Year', item, 'year' ) );
			}, 'Add certificate' ), false ) );

		formEl.appendChild( section( 'References', field( 'Referees, or “Available on request”', state, 'references', { type: 'textarea', rows: 3, wide: true } ), false ) );

		// Order details (not printed on the CV).
		var price = el( 'input', { type: 'number', min: '0', step: 'any', value: meta.price || '' } );
		price.addEventListener( 'input', function () { meta.price = parseFloat( price.value ) || 0; changed(); } );
		var paid = el( 'input', { type: 'checkbox', checked: meta.paid ? true : null } );
		paid.addEventListener( 'change', function () { meta.paid = paid.checked; changed(); } );
		var notes = el( 'textarea', { rows: 2, placeholder: 'Only visible to you' } );
		notes.value = meta.notes;
		notes.addEventListener( 'input', function () { meta.notes = notes.value; changed(); } );
		formEl.appendChild( section( 'Order (not printed on the CV)', [
			grid(
				el( 'label', { class: 'scb-field' }, el( 'span', { text: 'Price (' + C.currency + ')' } ), price ),
				el( 'label', { class: 'scb-check scb-paid-check' }, paid, ' Paid' )
			),
			el( 'label', { class: 'scb-field is-wide' }, el( 'span', { text: 'Notes' } ), notes )
		], true ) );
	}

	/* ---------- network ---------- */
	function post( fd ) {
		return fetch( C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' } )
			.then( function ( r ) { return r.text(); } )
			.then( function ( t ) {
				var j;
				try { j = JSON.parse( t ); } catch ( e ) { throw new Error( 'The server sent an unexpected answer. Please try again.' ); }
				if ( ! j.success ) { throw new Error( ( j.data && j.data.message ) || 'Something went wrong.' ); }
				return j.data;
			} );
	}

	function payload( action ) {
		var fd = new FormData();
		fd.append( 'action', action ); fd.append( 'nonce', C.nonce );
		fd.append( 'data', JSON.stringify( state ) );
		return fd;
	}

	/* ---------- preview ---------- */
	var frame = $( '#scb-preview-frame' );
	var box = $( '#scb-preview-box' );
	var scroller = $( '#scb-preview-scroll' );
	var PAGE_W = 794;

	function fit() {
		var h = 0;
		try { h = frame.contentDocument.documentElement.scrollHeight; } catch ( e ) { h = 1123; }
		var avail = scroller.clientWidth - 2;
		var s = Math.min( 1, avail / PAGE_W );
		frame.style.width = PAGE_W + 'px';
		frame.style.height = h + 'px';
		frame.style.transform = 'scale(' + s + ')';
		box.style.width = Math.round( PAGE_W * s ) + 'px';
		box.style.height = Math.round( h * s ) + 'px';
	}
	frame.addEventListener( 'load', fit );
	window.addEventListener( 'resize', fit );

	function schedulePreview() {
		clearTimeout( previewTimer );
		previewTimer = setTimeout( loadPreview, 450 );
	}
	function loadPreview() {
		var seq = ++previewSeq;
		$( '#scb-preview-state' ).textContent = 'Updating…';
		post( payload( 'scb_preview' ) ).then( function ( r ) {
			if ( seq !== previewSeq ) { return; }
			frame.srcdoc = r.html;
			$( '#scb-preview-state' ).textContent = '';
		} ).catch( function ( e ) {
			$( '#scb-preview-state' ).textContent = e.message;
		} );
	}

	/* ---------- save & export ---------- */
	var saveBtn = $( '#scb-save' );
	var exportBtns = [ $( '#scb-pdf' ), $( '#scb-docx' ), $( '#scb-pdfview' ) ];

	function syncButtons() {
		exportBtns.forEach( function ( b ) { b.title = meta.id ? '' : 'Saves the CV first'; } );
	}

	function save() {
		var fd = payload( 'scb_save' );
		fd.append( 'id', meta.id || 0 );
		fd.append( 'price', meta.price || 0 );
		fd.append( 'paid', meta.paid ? '1' : '0' );
		fd.append( 'notes', meta.notes || '' );
		saveBtn.disabled = true;
		status( 'Saving…' );
		return post( fd ).then( function ( r ) {
			var wasNew = ! meta.id;
			meta.id = r.id; exportsUrls = r.exports; dirty = false;
			if ( wasNew && window.history && history.replaceState ) { history.replaceState( null, '', r.editUrl ); }
			status( 'Saved at ' + r.time, 'ok' );
			syncButtons();
		} ).catch( function ( e ) {
			status( e.message, 'err' );
			throw e;
		} ).then( function ( v ) { saveBtn.disabled = false; return v; }, function ( e ) { saveBtn.disabled = false; throw e; } );
	}

	function ensureSaved() {
		return ( meta.id && ! dirty ) ? Promise.resolve() : save();
	}

	saveBtn.addEventListener( 'click', function () { save().catch( function () {} ); } );
	$( '#scb-pdf' ).addEventListener( 'click', function () {
		ensureSaved().then( function () { window.location.href = exportsUrls.pdf; } ).catch( function () {} );
	} );
	$( '#scb-docx' ).addEventListener( 'click', function () {
		ensureSaved().then( function () { window.location.href = exportsUrls.docx; } ).catch( function () {} );
	} );
	$( '#scb-pdfview' ).addEventListener( 'click', function () {
		var w = window.open( '', '_blank' );
		ensureSaved().then( function () {
			if ( w ) { w.location = exportsUrls.pdfview; } else { window.location.href = exportsUrls.pdfview; }
		} ).catch( function () { if ( w ) { w.close(); } } );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( ( e.ctrlKey || e.metaKey ) && e.key.toLowerCase() === 's' ) { e.preventDefault(); save().catch( function () {} ); }
	} );

	/* ---------- start ---------- */
	buildForm();
	syncButtons();
	updateTitle();
	loadPreview();
}() );
