/* global jQuery, masarAdmin, Chart */
( function ( $ ) {
	'use strict';

	var cfg = window.masarAdmin || {};

	function post( action, data ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce || '' );
		Object.keys( data || {} ).forEach( function ( key ) {
			if ( Array.isArray( data[ key ] ) ) {
				data[ key ].forEach( function ( id ) { body.append( key + '[]', id ); } );
			} else {
				body.append( key, data[ key ] );
			}
		} );
		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function initSortable() {
		if ( ! $.fn.sortable )  {
			return;
		}
		$( '.masar-lane-list' ).not( '.ui-sortable' ).each( function () {
			var lane = $( this );
			lane.sortable( {
				items: '.masar-task-row',
				handle: '.masar-drag',
				connectWith: '.masar-lane-list[data-project="' + lane.data( 'project' ) + '"]',
				placeholder: 'masar-task-placeholder',
				update: function () {
					var ids = lane.children( '.masar-task-row' ).map( function () {
						return this.dataset.taskId;
					} ).get();
					lane.children( '.masar-lane-empty' ).toggle( ! ids.length );
					if ( ! ids.length ) {
						return;
					}
					var board = lane.closest( '.masar-board' );
					board.attr( 'aria-busy', 'true' );
					post( 'masar_reorder', { lane: lane.data( 'lane' ), ids: ids } ).then( function ( res ) {
						if ( ! res || ! res.success || res.data.count !== ids.length ) {
							throw new Error();
						}
					} ).catch( function () {
						window.alert( cfg.i18n.error );
						window.location.reload();
					} ).finally( function () {
						board.removeAttr( 'aria-busy' );
					} );
				}
			} );
		} );
	}

	function initCopy() {
		document.addEventListener( 'click', function ( event ) {
			var trigger = event.target.closest( '[data-masar-copy]' );
			if ( ! trigger ) {
				return;
			}
			event.preventDefault();
			var value = trigger.getAttribute( 'data-masar-copy' );
			function manualCopy() {
				window.prompt( cfg.copy, value );
			}
			if ( ! navigator.clipboard || ! navigator.clipboard.writeText ) {
				manualCopy();
				return;
			}
			navigator.clipboard.writeText( value ).then( function () {
				var original = trigger.textContent;
				trigger.textContent = cfg.copied;
				window.setTimeout( function () { trigger.textContent = original; }, 1500 );
			}, manualCopy );
		} );
	}

	function initMedia() {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		document.addEventListener( 'click', function ( event ) {
			var single = event.target.closest( '[data-masar-media]' );
			var multi = event.target.closest( '[data-masar-media-multi]' );
			if ( ! single && ! multi ) {
				return;
			}
			event.preventDefault();
			var button = single || multi;
			var field = document.getElementById( button.getAttribute( single ? 'data-masar-media' : 'data-masar-media-multi' ) );
			if ( ! field ) {
				return;
			}
			var frame = window.wp.media( {
				multiple: !! multi,
				library: { type: 'image' }
			} );
			frame.on( 'select', function () {
				var selection = frame.state().get( 'selection' );
				var ids = [];
				selection.each( function ( item ) {
					ids.push( item.id );
				} );
				field.value = ids.join( ',' );
				if ( single && field.id === 'masar-logo-id' ) {
					var cell = $( field ).closest( 'td' );
					cell.find( '.masar-logo-preview' ).remove();
					$( '<img>', { 'class': 'masar-logo-preview', alt: '', src: selection.first().get( 'url' ) } ).appendTo( cell );
				}
				var preview = document.querySelector( '[data-masar-media-preview="' + field.id + '"]' );
				if ( preview ) {
					preview.textContent = ids.length ? ids.join( ', ' ) : '';
				}
			} );
			frame.open();
		} );
	}

	function initCurrentToggle() {
		$( document ).on( 'click', '[data-masar-current]', function ( event ) {
			event.preventDefault();
			var button = $( this );
			var taskId = button.data( 'masar-current' );
			post( 'masar_task_current', { task_id: taskId } ).then( function ( res ) {
				if ( res && res.success ) {
					window.location.reload();
				}
			} );
		} );
	}

	function initStatusButtons() {
		$( document ).on( 'click', '[data-masar-status]', function ( event ) {
			event.preventDefault();
			var button = $( this );
			post( 'masar_task_status', {
				task_id: button.data( 'task' ),
				status: button.data( 'masar-status' )
			} ).then( function ( res ) {
				if ( res && res.success ) {
					window.location.reload();
				} else {
					window.alert( ( res && res.data && res.data.message ) || 'Change failed.' );
				}
			} );
		} );
	}

	function initCharts() {
		var holder = document.getElementById( 'masar-admin-chart-data' );
		if ( ! holder || ! window.Chart ) {
			return;
		}
		var payload;
		try {
			payload = JSON.parse( holder.textContent );
		} catch ( error ) {
			return;
		}
		// One chart per KPI.
		payload.forEach( function ( item ) {
			var canvas = document.getElementById( 'masar-admin-chart-' + item.id );
			var data = item.data || {};
			if ( ! canvas || ! data.datasets ) {
				return;
			}
			new Chart( canvas, {
				type: 'line',
				data: { labels: data.labels || [], datasets: data.datasets },
				options: {
					responsive: true,
					maintainAspectRatio: false,
					interaction: { mode: 'index', intersect: false },
					plugins: {
						legend: { position: 'bottom' },
						annotation: { annotations: data.annotations || {} }
					},
					scales: {
						x: { grid: { display: false }, reverse: 'rtl' === document.documentElement.dir },
						y: { beginAtZero: false }
					}
				}
			} );
		} );
	}

	function initFileLists() {
		$( document ).on( 'click', '[data-masar-file-remove]', function ( event ) {
			event.preventDefault();
			var row = this.closest( 'li' );
			if ( row ) {
				row.remove();
			}
		} );
	}

	function initAppearance() {
		var root = document.querySelector( '[data-masar-appearance]' );
		if ( ! root ) {
			return;
		}

		var frame = root.querySelector( '[data-masar-preview]' );
		var base = frame ? frame.getAttribute( 'data-preview-base' ) : '';
		var defaults = {};
		try {
			defaults = JSON.parse( root.getAttribute( 'data-theme-defaults' ) || '{}' );
		} catch ( error ) {
			defaults = {};
		}

		function themeValue() {
			var checked = root.querySelector( 'input[name="portal_theme"]:checked' );
			return checked ? checked.value : 'cards';
		}

		function colorValue( kind ) {
			var reset = root.querySelector( '[data-masar-reset="' + kind + '"]' );
			if ( reset && reset.checked ) {
				return '';
			}
			var input = root.querySelector( '[data-masar-color="' + kind + '"]' );
			return input ? input.value : '';
		}

		function effectiveColor( kind ) {
			var value = colorValue( kind );
			if ( value ) {
				return value;
			}
			var theme = defaults[ themeValue() ] || {};
			return theme[ kind ] || '';
		}

		function luminance( hex ) {
			hex = String( hex || '' ).replace( '#', '' );
			if ( 3 === hex.length ) {
				hex = hex[ 0 ] + hex[ 0 ] + hex[ 1 ] + hex[ 1 ] + hex[ 2 ] + hex[ 2 ];
			}
			var parts = hex.match( /[0-9a-f]{2}/gi ) || [ '00', '00', '00' ];
			var channels = parts.slice( 0, 3 ).map( function ( pair ) {
				var value = parseInt( pair, 16 ) / 255;
				return value <= 0.03928 ? value / 12.92 : Math.pow( ( value + 0.055 ) / 1.055, 2.4 );
			} );
			return 0.2126 * channels[ 0 ] + 0.7152 * channels[ 1 ] + 0.0722 * channels[ 2 ];
		}

		function ratio( first, second ) {
			var one = luminance( first );
			var two = luminance( second );
			return ( Math.max( one, two ) + 0.05 ) / ( Math.min( one, two ) + 0.05 );
		}

		function readableOn( hex ) {
			return ratio( hex, '#ffffff' ) >= ratio( hex, '#0b1220' ) ? '#ffffff' : '#0b1220';
		}

		function mixHex( base, target, amount ) {
			var a = String( base || '' ).replace( '#', '' );
			var b = String( target || '' ).replace( '#', '' );
			if ( 3 === a.length ) {
				a = a[ 0 ] + a[ 0 ] + a[ 1 ] + a[ 1 ] + a[ 2 ] + a[ 2 ];
			}
			if ( 3 === b.length ) {
				b = b[ 0 ] + b[ 0 ] + b[ 1 ] + b[ 1 ] + b[ 2 ] + b[ 2 ];
			}
			var out = '#';
			for ( var i = 0; i < 3; i++ ) {
				var from = parseInt( a.substr( i * 2, 2 ), 16 );
				var to = parseInt( b.substr( i * 2, 2 ), 16 );
				var value = Math.round( from + ( ( to - from ) * amount ) );
				out += ( '0' + value.toString( 16 ) ).slice( -2 );
			}
			return out;
		}

		function refreshContrast() {
			var anyFail = false;
			root.querySelectorAll( '[data-contrast-row]' ).forEach( function ( row ) {
				var first = row.getAttribute( 'data-contrast-first' );
				var second = row.getAttribute( 'data-contrast-second' ) || '#ffffff';
				var use = row.getAttribute( 'data-contrast-use' );
				var soft = row.getAttribute( 'data-contrast-soft' );

				if ( soft ) {
					second = mixHex(
						effectiveColor( soft ),
						row.getAttribute( 'data-contrast-surface' ) || '#ffffff',
						0.88
					);
				} else if ( use ) {
					var brand = effectiveColor( use );
					if ( 'Text on the brand colour' === row.getAttribute( 'data-contrast-row' ) ) {
						first = readableOn( brand );
						second = brand;
					} else {
						first = brand;
					}
				}
				if ( ! first ) {
					return;
				}

				var value = ratio( first, second );
				var pass = value >= 4.5;
				if ( ! pass ) {
					anyFail = true;
				}
				row.className = pass ? 'is-pass' : 'is-fail';
				var swatch = row.querySelector( '.masar-contrast-swatch' );
				if ( swatch ) {
					swatch.style.background = second;
					swatch.style.color = first;
				}
				var strong = row.querySelector( 'strong' );
				if ( strong ) {
					strong.textContent = value.toFixed( 2 ) + ':1';
				}
				var verdict = row.querySelector( '.masar-contrast-verdict' );
				if ( verdict ) {
					verdict.textContent = pass
						? ( window.masarAppearanceStrings ? window.masarAppearanceStrings.pass : 'passes AA' )
						: ( window.masarAppearanceStrings ? window.masarAppearanceStrings.fail : 'fails AA (needs 4.5:1)' );
				}
			} );

			var warning = root.querySelector( '[data-contrast-warning]' );
			if ( warning ) {
				warning.hidden = ! anyFail;
			}
		}

		function refreshPreview() {
			if ( ! frame || ! base ) {
				return;
			}
			var params = [ 'masar_preview=1', 'masar_theme=' + encodeURIComponent( themeValue() ) ];
			var primary = colorValue( 'primary' ).replace( '#', '' );
			var accent = colorValue( 'accent' ).replace( '#', '' );
			if ( primary ) {
				params.push( 'masar_primary=' + encodeURIComponent( primary ) );
			}
			if ( accent ) {
				params.push( 'masar_accent=' + encodeURIComponent( accent ) );
			}
			frame.src = base + ( base.indexOf( '?' ) > -1 ? '&' : '?' ) + params.join( '&' );
		}

		var timer = null;
		function schedule() {
			refreshContrast();
			window.clearTimeout( timer );
			timer = window.setTimeout( refreshPreview, 350 );
		}

		root.addEventListener( 'change', schedule );
		root.addEventListener( 'input', function ( event ) {
			if ( event.target.matches( '[data-masar-color]' ) ) {
				schedule();
			}
		} );

		root.querySelectorAll( '[data-masar-preview-size]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				if ( ! frame ) {
					return;
				}
				frame.classList.toggle( 'is-mobile', 'mobile' === button.getAttribute( 'data-masar-preview-size' ) );
			} );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var active = document.querySelector( '.masar-side [aria-current=page]' );
		if ( active && window.matchMedia( '(max-width:960px)' ).matches ) {
			var nav = active.closest( 'nav' );
			nav.scrollLeft += active.getBoundingClientRect().left - nav.getBoundingClientRect().left - ( nav.clientWidth - active.offsetWidth ) / 2;
		}
		var template = $( '#masar-new-client select[name=template_id]' );
		template.on( 'change', function () {
			$( '#masar-new-client input[name=start_date]' ).closest( 'tr' ).prop( 'hidden', this.value === '0' );
		} ).trigger( 'change' );
		var find = document.getElementById( 'masar-find' );
		if ( find ) {
			find.hidden = false;
			find.addEventListener( 'input', function () {
				var term = find.value.trim().toLocaleLowerCase();
				var visible = 0;
				document.querySelectorAll( '.masar-client-card' ).forEach( function ( card ) {
					card.hidden = ! card.querySelector( 'h2' ).textContent.toLocaleLowerCase().includes( term );
					if ( ! card.hidden ) { visible++; }
				} );
				document.getElementById( 'masar-no-results' ).hidden = !! visible;
			} );
		}
		$( '.masar-jump' ).on( 'click', function () {
			var panel = document.getElementById( this.hash.slice( 1 ) );
			panel.open = true;
			panel.querySelector( 'input[name=title]' ).focus();
		} );
		$( '.masar-wrap form.masar-danger' ).on( 'submit', function () {
			return window.confirm( cfg.confirm );
		} );
		$( '[data-masar-media-clear]' ).on( 'click', function () {
			document.getElementById( this.dataset.masarMediaClear ).value = '0';
			$( this ).closest( 'td' ).find( 'img' ).remove();
		} );
		$( '.masar-wrap .form-table tr' ).each( function () {
			var control = this.querySelector( 'td input:not([type=hidden]),td select,td textarea' );
			var label = this.querySelector( 'th label' );
			if ( label && control && ! control.hasAttribute( 'aria-label' ) ) {
				control.setAttribute( 'aria-label', label.textContent );
			}
		} );
		$( document ).on( 'masar:sort', initSortable );
		initSortable();
		initCopy();
		initMedia();
		initCurrentToggle();
		initStatusButtons();
		initCharts();
		initFileLists();
		initAppearance();
	} );
}( jQuery ) );

/* Workspace interactions. */
jQuery(function ($) {
	'use strict';
	const root = document.querySelector('.masar-wrap');
	if (!root) return;
	const cfg = window.masarAdmin, t = key => cfg.labels[key] || key;
	const el = (tag, cls, text) => {
		const node = document.createElement(tag);
		if (cls) node.className = cls;
		if (text !== undefined) node.textContent = text;
		return node;
	};
	const btn = (label, fn, cls = 'button') => {
		const b = el('button', cls, t(label));
		b.type = 'button'; b.addEventListener('click', fn); return b;
	};
	const cache = {
		get(key) { try { return sessionStorage.getItem('masar:' + cfg.user + ':' + key); } catch(e) { return null; } },
		set(key, value) { try { sessionStorage.setItem('masar:' + cfg.user + ':' + key, value); } catch(e) { return; } }
	};
	function theme(on) {
		root.classList.toggle('mr-dark', on);
		$('[data-mr-toggle=dark]').attr('aria-pressed', on);
		cache.set('dark', on ? '1' : '0');
	}
	theme(cache.get('dark') === '1');
	$('[data-mr-toggle=dark]').on('click', () => theme(!root.classList.contains('mr-dark')));
	$('[data-mr-toggle=nav]').on('click', function () {
		const nav = this.closest('.mr-bar').nextElementSibling;
		nav.hidden = !nav.hidden; this.setAttribute('aria-expanded', !nav.hidden);
	});
	$('.mr-menu select').on('change', function () {
		for (const link of this.parentNode.querySelectorAll('[data-mr-quick]')) {
			const url = new URL(link.href); url.searchParams.set('id', this.value); link.href = url;
		}
	});
	$('.mr-print').on('click', () => window.print());
	$('.mr-sections').sortable({handle:'.dashicons-move'});
	$('.mr-sections button').on('click', function () {
		const row = this.parentNode;
		if (this.dataset.shift === '-1') row.previousElementSibling?.before(row);
		else row.nextElementSibling?.after(row);
		this.focus();
	});
	function draft(form, key) {
		const fields = Array.from(form.elements).filter(f => f.name && !['hidden','password','file','submit'].includes(f.type));
		const status = el('small','mr-draft'); status.setAttribute('role','status'); form.prepend(status);
		const snapshot = () => fields.map(f => f.type === 'checkbox' ? f.checked : f.value);
		const initial = snapshot();
		function restore(values) {
			if (values.length !== fields.length) return;
			fields.forEach((f,i) => {
				if (f.type === 'checkbox') f.checked = !!values[i];
				else f.value = values[i];
				f.dispatchEvent(new Event('change', { bubbles:true }));
			});
		}
		const saved = cache.get(key);
		if (saved) {
			status.append(btn('Restore draft', () => { restore(JSON.parse(saved)); status.replaceChildren(); }),
				btn('Discard', () => { cache.set(key,''); status.replaceChildren(); }));
		}
		form.addEventListener('input', () => {
			cache.set(key,JSON.stringify(snapshot()));
			status.replaceChildren(document.createTextNode(t('Draft saved')+' '),btn('Undo', () => {
				restore(initial); cache.set(key,''); status.replaceChildren();
			}));
		});
		form.addEventListener('submit', () => cache.set(key,''));
	}
	function setup(form) {
		const fields = form.querySelector('.mr-setup');
		const steps = ['Identity','Service','Plan','Goals','Appearance','Share'];
		const nav = el('div','mr-wizard'), page = el('div','mr-page'), actions = el('div','mr-actions');
		const preview = el('section','mr-sample'), submit = form.querySelector('button[type=submit]');
		const groups = [['name','contact_name','contact_email','logo_attachment_id'],['service','currency','portal_language','scope_text'],['template_id','start_date'],['planned','goal','target'],['portal_theme','brand_primary'],['create_access']];
		const panels = groups.map((names,i) => {
			const panel = el('section','mr-grid');
			names.forEach(name => {
				const input = form.elements.namedItem(name);
				if (!input) return;
				if (name === 'logo_attachment_id') {
					const holder = el('div'); holder.append(input, fields.querySelector('button')); panel.append(holder); return;
				}
				const row = input.closest('tr');
				if (!row) { panel.append(input.closest('label')); return; }
				const label = el('label','', row.querySelector('th').innerText);
				label.append(input); const help = row.querySelector('.description'); if (help) label.append(help);
				panel.append(label);
			});
			page.append(panel);
			nav.append(btn((i+1)+' · '+t(steps[i]), () => show(i)));
			return panel;
		});
		form.querySelector('table').remove(); fields.remove();
		let step = 0;
		const back = btn('Back',()=>show(step-1)), next = btn('Next',()=>show(step+1),'button button-primary');
		const skip = btn('Skip',()=>show(5));
		actions.append(back,skip,next,submit); form.append(nav,page,preview,actions);
		const f = form.elements;
		function refresh() {
			f.start_date.parentNode.hidden = f.template_id.value === '0';
			preview.dataset.skin = f.portal_theme.value;
			preview.style.setProperty('--brand',f.brand_primary.value);
			preview.replaceChildren(el('small','',t('Sample preview')), el('h2','',f.namedItem('name').value || t('Identity')),
				el('p','',f.service.selectedOptions[0]?.textContent + ' · ' + f.currency.value),
				el('strong','',(f.goal.value || t('Goal')) + '   ' + f.target.value), el('div','mr-meter'));
			const logo = page.querySelector('.masar-logo-preview');
			if (logo) preview.prepend(logo.cloneNode());
		}
		function show(i) {
			if (i > step) {
				const invalid = Array.from(form.elements).find(field => !field.validity.valid);
				if (invalid) {
					i = panels.findIndex(panel=>panel.contains(invalid));
					if (i < 0) return;
					setTimeout(()=>invalid.reportValidity(),0);
				}
			}
			step = i;
			panels.forEach((panel,n)=>{panel.hidden = n!==i;nav.children[n].classList.toggle('selected',n===i);});
			back.hidden = i===0; submit.hidden = i!==5; next.hidden = i===5; skip.hidden = i===0 || i>=4;
			preview.hidden = i<4; refresh();
		}
		form.addEventListener('input',refresh);form.addEventListener('change',refresh);
		form.addEventListener('keydown', e => { if (e.key==='Enter' && e.target.tagName==='INPUT' && step<5) {e.preventDefault(); show(step+1);} });
		draft(form,'new-client'); show(0);
	}
	const onboarding = root.querySelector('#masar-new-client form');
	if (onboarding) setup(onboarding);
	root.querySelectorAll('form').forEach(form => {
		if (form.elements.masar_action?.value==='update_save' && !form.elements.update_id) draft(form,'update-'+form.elements.client_id.value);
	});
	function progress(field) {
		const items = Array.from(field.querySelectorAll('fieldset label')).filter(l=>l.querySelector('input[type=text]').value.trim());
		const pct = items.length ? Math.round(100*items.filter(l=>l.firstChild.checked).length/items.length) : 0;
		field.querySelector('progress').value = pct;field.querySelector('output').textContent=pct+'%';
	}
	$(root).on('click','.mr-add',function () {
		const fs = this.parentNode, name = fs.dataset.list+'['+fs.querySelectorAll('label').length+']';
		const row = el('label'), done = el('input'), text = el('input');
		done.type='checkbox';done.name=name+'[done]'; text.type='text';text.name=name+'[text]';
		row.append(done,text);this.before(row);text.focus();
	}).on('input','.mr-extra',function(){progress(this);});
	function editor(project, row) {
		const details = row.querySelector('.masar-task-edit'), form = details.querySelector('form');
		const dialog = el('dialog','mr-drawer'), cancel = btn('Close',()=>dialog.close());
		const message = el('p');message.setAttribute('role','alert');
		dialog.append(cancel,el('h2','',row.querySelector('.masar-task-title').textContent),form,message);
		root.append(dialog); dialog.showModal();
		dialog.onclose = () => { details.append(form);dialog.remove(); };
		form.onsubmit = async event => { 
			event.preventDefault();
			const data = new FormData(form);data.set('action','masar_edit_task');
			const save = form.querySelector('[type=submit]');save.disabled=true;
			try {
				const result = await (await fetch(cfg.ajaxUrl,{method:'POST',body:data})).json();
				if (!result.success) throw new Error(result.data || cfg.i18n.error);
				const page = new DOMParser().parseFromString(result.data,'text/html');
				const replacement = page.querySelector('.masar-project');
				if (!replacement) throw new Error(cfg.i18n.error);
				dialog.close();project.replaceWith(replacement);board(replacement);
				$(document).trigger('masar:sort');
			} catch(error) {message.textContent=error.message;} finally {save.disabled=false;}
		};
	}
	function board(project) {
		const grid = project.querySelector('.masar-board'), tools = el('div','mr-actions'), view = el('div','mr-view');
		grid.before(tools,view);
		const rows = Array.from(grid.querySelectorAll('.masar-task-row'));
		const tasks = rows.map(row=>{
			const form = row.querySelector('.masar-task-edit form');
			const title = row.querySelector('.masar-task-title').textContent;
			const open=()=>editor(project,row);
			row.querySelector('.masar-task-edit summary').onclick=e=>{e.preventDefault(); open();};
			return {row,title,open,date:form.elements.due_date.value,status:form.elements.status.selectedOptions[0]?.textContent};
		}).sort((a,b)=>(a.date||'z').localeCompare(b.date||'z'));
		project.querySelectorAll('.mr-extra').forEach(progress);
		const add = project.querySelector('.masar-add-task');
		draft(add.querySelector('form'),'task-'+project.dataset.project);
		project.querySelector('.masar-jump').onclick = ()=>{add.open=true;add.querySelector('[name=title]').focus();};
		let month = new Date();month.setDate(1);
		function render(mode) {
			cache.set('view'+project.dataset.project,mode);
			Array.from(tools.children).forEach(b=>b.classList.toggle('selected',b.dataset.view===mode));
			grid.hidden=mode!=='Board';view.replaceChildren();view.className='mr-view mr-'+mode;
			if (!grid.hidden) return;
			const item = task => btn(task.title,task.open,'mr-item');
			if (mode==='Calendar') {
				const year=month.getFullYear(),m=month.getMonth(),days=new Date(year,m+1,0).getDate();
				const controls=el('div','mr-actions'),calendar=el('div','mr-month');
				const shift = delta => {month.setMonth(m+delta); render(mode);};
				controls.append(btn('Back',()=>shift(-1)),el('b','',month.toLocaleDateString(document.documentElement.lang,{month:'long',year:'numeric'})),btn('Next',()=>shift(1)));
				for(let d=0;d<7;d++) calendar.append(el('small','',new Date(2023,0,d+1).toLocaleDateString(document.documentElement.lang,{weekday:'short'})));
				for(let i=0;i<month.getDay();i++) calendar.append(el('div'));
				for(let day=1;day<=days;day++){
					const cell=el('div','',day), date=year+'-'+String(m+1).padStart(2,'0')+'-'+String(day).padStart(2,'0');
					tasks.filter(task=>task.date===date).forEach(task=>cell.append(item(task)));calendar.append(cell);
				}
				view.append(controls,calendar);
				tasks.filter(task=>!task.date).forEach(task=>view.append(el('small','',t('No date')),item(task)));
			} else {
				let previous='';
				for(const task of tasks){
					const date = task.date || t('No date');
					if(mode==='Timeline' && previous!==date) view.append(el('h3','',date));
					previous=date;
					const line=el('div','mr-line');
					line.append(item(task),el('span','',task.status),el('time','',date));view.append(line);
				}
			}
			if (!tasks.length) view.append(el('p','',t('No tasks')));
		}
		['Board','List','Calendar','Timeline'].forEach(mode=>{
			const button=btn(mode,()=>render(mode));button.dataset.view=mode;tools.append(button);
		});
		render(location.hash.startsWith('#masar-task-')?'Board':cache.get('view'+project.dataset.project)||'Board');
	}
	root.querySelectorAll('.masar-project').forEach(board);
	if (location.hash==='#mr-new') {
		const add=root.querySelector('.masar-add-task');if(add) add.open=true;
		const field=(add || root).querySelector('input[name=title]');if(field)field.focus();
	}

	function builder(input) {
		const form = input.form;
		let model; try { model=JSON.parse(input.value); } catch(e){ return; }
		model.phases ||= [];model.kpis ||= [];
		const box=el('div','mr-builder');form.querySelector('table').after(box);input.closest('tr').hidden=true;
		const history=[];
		const sync=()=>{input.value=JSON.stringify(model);};
		function change(fn) {history.push(JSON.stringify(model));fn();sync();draw();}
		function field(row,key,label,options) {
			const wrapper=el('label','',t(label)), control=el(options?'select':'input');
			if(options) Object.entries(options).forEach(([value,text])=>control.add(new Option(t(text),value)));
			const numeric=['duration','offset','due_offset'].includes(key);
			if(numeric){control.type='number';control.min=key==='duration'?1:0;}
			control.required=true;
			control.value=row[key]??(options?Object.keys(options)[0]:numeric?0:'');
			control.oninput=()=>{row[key]=numeric?Number(control.value):control.value;sync();};
			wrapper.append(control);return wrapper;
		}
		function draw(){
			box.replaceChildren();
			const remove=(arr,i)=>btn('Remove',()=>change(()=>arr.splice(i,1)));
			model.phases.forEach((phase,i)=>{
				const panel=el('fieldset'),head=el('div','mr-grid');phase.tasks ||= [];
				head.append(field(phase,'title','Phase'),field(phase,'offset','Start day'),field(phase,'duration','Duration'),remove(model.phases,i));panel.append(head);
				phase.tasks.forEach((task,j)=>{
					const row=el('div','mr-grid');row.append(field(task,'title','Task'),field(task,'lane','Board',{now:'Now',next:'Next',later:'Later'}),field(task,'due_offset','Due after'),field(task,'visibility','Share',{public:'Public',internal:'Internal'}),remove(phase.tasks,j));panel.append(row);
				});
				panel.append(btn('Add task',()=>change(()=>phase.tasks.push({title:'',lane:'next',due_offset:1,visibility:'public'}))));box.append(panel);
			});
			box.append(btn('Add phase',()=>change(()=>model.phases.push({title:'',duration:7,offset:model.phases.reduce((m,p)=>Math.max(m,+p.offset + +p.duration),0),tasks:[]}))));
			model.kpis.forEach((kpi,i)=>{
				const row=el('div','mr-grid');row.append(field(kpi,'name','Name'),field(kpi,'unit','KPI',cfg.units),field(kpi,'direction','Goal',{higher_better:'Higher is better',lower_better:'Lower is better'}),remove(model.kpis,i));box.append(row);
			});
			box.append(btn('Add KPI',()=>change(()=>model.kpis.push({name:'',unit:'number',direction:'higher_better'}))));
			if(history.length)box.append(btn('Undo',()=>{model=JSON.parse(history.pop());draw();sync();}));
		}
		draw();
	}
	$(root).on('dragover','.mr-drop',function(event){
		event.preventDefault();this.classList.add('mr-hover');
	}).on('dragleave','.mr-drop',function(){this.classList.remove('mr-hover');})
	.on('drop','.mr-drop',function(event){
		event.preventDefault();this.classList.remove('mr-hover');
		const files=event.originalEvent.dataTransfer.files;
		if(files.length !== 1){window.alert(cfg.i18n.error);return;}
		this.querySelector('input').files=files;
	});
	const structure=root.querySelector('textarea[name=structure]');
	if(structure)builder(structure);
});
