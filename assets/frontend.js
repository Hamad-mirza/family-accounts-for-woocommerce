( function () {
	// Ask before deleting a child.
	document.addEventListener( 'submit', function ( event ) {
		var text = event.target.getAttribute( 'data-confirm' );
		if ( event.target.classList.contains( 'fawc-delete' ) && text && ! window.confirm( text ) ) {
			event.preventDefault();
		}
	} );

	// Add a child at checkout.
	var checkout = '';

	document.addEventListener( 'click', function ( event ) {
		var dialog = document.getElementById( 'fawc-dialog' );
		var button = event.target.closest( '.fawc-add-child' );

		if ( ! dialog || ! dialog.showModal ) {
			return; // The button is a normal link to the Manage Children page.
		}
		if ( button ) {
			event.preventDefault();
			checkout = button.getAttribute( 'data-checkout' );
			dialog.showModal();
		} else if ( event.target.closest( '.fawc-dialog-close' ) ) {
			dialog.close();
		}
	} );

	function useChild( child ) {
		var select = document.getElementById( 'selected_child' );

		if ( checkout === 'block' || ! select ) {
			// The block checkout reads its options when the page loads. The new child comes back selected.
			window.location.reload();
			return;
		}

		select.add( new Option( child.name, child.id ) );
		select.value = child.id;
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		document.getElementById( 'wc-child-selection' ).hidden = false;
		document.querySelectorAll( '.fawc-no-children' ).forEach( function ( el ) {
			el.remove();
		} );
	}

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		var dialog = form.closest( '#fawc-dialog' );
		if ( ! dialog ) {
			return;
		}
		event.preventDefault();

		var message = form.querySelector( '.fawc-message' );
		var submit = form.querySelector( '[type="submit"]' );
		message.hidden = true;
		submit.disabled = true;

		fetch( form.getAttribute( 'action' ), { method: 'POST', credentials: 'same-origin', body: new FormData( form ) } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw result && typeof result.data === 'string' ? result.data : '';
				}
				form.reset();
				dialog.close();
				useChild( result.data );
			} )
			.catch( function ( error ) {
				message.textContent = typeof error === 'string' && error ? error : form.getAttribute( 'data-error' );
				message.hidden = false;
			} )
			.finally( function () {
				submit.disabled = false;
			} );
	} );
} )();
