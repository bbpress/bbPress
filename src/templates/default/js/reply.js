/**
 * Move and restore the threaded reply form.
 *
 * @package bbPress
 */

var addReply = {

	/**
	 * Move the reply form when "Reply" is clicked.
	 *
	 * @since 2.6.2 bbPress (r6964)
	 * @param {string} replyId
	 * @param {string} parentId
	 * @param {string} respondId
	 * @param {string} postId
	 * @returns {undefined|Boolean}
	 */
	moveForm: function ( replyId, parentId, respondId, postId ) {

		/* Get initial elements */
		var t       = this,
			reply   = t.getElement( replyId ),
			respond = t.getElement( respondId ),
			cancel  = t.getElement( 'bbp-cancel-reply-to-link' ),
			parent  = t.getElement( 'bbp_reply_to' ),
			post    = t.getElement( 'bbp_topic_id' );

		/* Remove the editor, if its already been moved */
		t.removeEditor();

		/* Bail to avoid errors */
		if ( ! reply || ! respond || ! cancel || ! parent ) {
			return;
		}

		t.respondId = respondId;
		t.replyId   = replyId;
		postId      = postId || false;

		/* Setup a temporary div for relocating back when clicking cancel */
		if ( ! t.getElement( 'bbp-temp-form-div' ) ) {
			var div = document.createElement( 'div' );

			div.id            = 'bbp-temp-form-div';
			div.style.display = 'none';

			respond.parentNode.appendChild( div );
		}

		/* Relocate the element */
		reply.parentNode.appendChild( respond );

		if ( post && postId ) {
			post.value = postId;
		}

		parent.value         = parentId;
		cancel.style.display = '';

		/* Add the editor where it now belongs */
		t.addEditor();

		/**
		 * When canceling a Reply.
		 *
		 * @since 2.6.2 bbPress (r6964)
		 * @returns {undefined|Boolean}
		 */
		cancel.onclick = function () {
			return t.cancelForm( this );
		};

		t.scrollToForm();
		t.focusEditor();

		/* Prevent click from going through */
		return false;
	},

	/**
	 * Cancel the reply form.
	 *
	 * @since 2.6.6 bbPress (r7148)
	 * @param {HTMLElement} [link] The "Cancel" link, when it was used.
	 * @returns {undefined|Boolean}
	 */
	cancelForm: function ( link ) {
		var r       = addReply,
			temp    = r.getElement( 'bbp-temp-form-div' ),
			cancel  = r.getElement( 'bbp-cancel-reply-to-link' ),
			respond = r.getElement( r.respondId );

		r.removeEditor();

		/* Allow click to go through */
		if ( ! temp || ! respond ) {
			return;
		}

		r.getElement( 'bbp_reply_to' ).value = '0';

		temp.parentNode.insertBefore( respond, temp );
		temp.parentNode.removeChild( temp );

		cancel.style.display = 'none';
		cancel.onclick       = null;

		r.addEditor();

		/* "Cancel" goes back to the "Reply" link that was used, other links go to the form */
		var reply  = r.getElement( r.replyId ),
			opener = link && reply && reply.querySelector( '.bbp-reply-to-link' );

		if ( opener ) {
			opener.focus();
		} else {
			r.scrollToForm();
			r.focusEditor();
		}

		/* Prevent click from going through */
		return false;
	},

	/**
	 * Put keyboard focus in the first reply field that needs input.
	 *
	 * @since 2.7.0 bbPress
	 * @returns {void}
	 */
	focusEditor: function () {
		var editor = typeof ( tinyMCE ) !== 'undefined' && tinyMCE.get( 'bbp_reply_content' ),
			field  = this.getElement( 'bbp_reply_content' ),
			author = this.getElement( 'bbp_anonymous_author' );

		/* A guest with no name yet starts at the name field, above the content */
		if ( author && ! author.value ) {
			author.focus( { preventScroll: true } );
		} else if ( editor && ! editor.isHidden() ) {

			/* Focusing a just-moved editor at once adds an empty paragraph in Firefox */
			window.setTimeout( function () {
				editor.focus();
			}, 100 );
		} else if ( field ) {
			field.focus( { preventScroll: true } );
		}
	},

	/**
	 * Scrolls to the top of the page.
	 *
	 * @since 2.6.2 bbPress (r6964)
	 * @return {void}
	 */
	scrollToForm: function() {

		/* Get initial variables to start computing boundaries */
		var t           = this,
			form        = t.getElement( 'new-post' ),
			elemRect    = form.getBoundingClientRect(),
			position    = window.pageYOffset - (document.clientTop || 0),
			destination = ( position + elemRect.top ),
			negative    = ( destination < position ),
			adminbar    = t.getElement( 'wpadminbar'),
			offset      = 0,
			distance    = 0;

		/* Offset by the adminbar */
		if ( adminbar && ( typeof ( adminbar ) !== 'undefined' ) ) {
			offset = adminbar.scrollHeight;
		}

		/* Compute the difference, depending on direction */
		distance = true === negative ? ( position - destination ) : ( destination - position );

		/* Do some math to compute the animation steps */
		var vast       = ( distance > 800 ),
			speed_step = vast ? 30 : 20,
			speed      = Math.min( 12, Math.round( distance / speed_step ) ),
			step       = Math.round( distance / speed_step ),
			steps      = [],
			timer      = 0;

		function scrollStep() {
			window.scrollTo( 0, steps.shift() );
		}

		/* Scroll up */
		if ( true === negative ) {
			while ( position > destination ) {
				position -= step;

				if ( position < destination ) {
					position = destination;
				}

				steps.push( position - offset );

				setTimeout( scrollStep, timer * speed );

				timer++;
			}

		/* Scroll down */
		} else {
			while ( position < destination ) {
				position += step;

				if ( position > destination ) {
					position = destination;
				}

				steps.push( position - offset );

				setTimeout( scrollStep, timer * speed );

				timer++;
			}
		}
	},

	/**
	 * Get an element by ID
	 *
	 * @since 2.6.2 bbPress (r6964)
	 * @param {string} e
	 * @returns {HTMLElement} Element
	 */
	getElement: function (e) {
		return document.getElementById(e);
	},

	/**
	 * Remove the Editor
	 *
	 * @since 2.6.2 bbPress (r6964)
	 * @returns {void}
	 */
	removeEditor: function () {

		/* Bail to avoid error */
		if ( typeof ( tinyMCE ) === 'undefined' ) {
			return;
		}

		var tmce = tinyMCE.get( 'bbp_reply_content' );

		if ( tmce && ! tmce.isHidden() ) {
			this.mode = 'tmce';
			tmce.remove();

		} else {
			this.mode = 'html';
		}
	},

	/**
	 * Add the Editor
	 *
	 * @since 2.6.2 bbPress (r6964)
	 * @returns {void}
	 */
	addEditor: function () {

		/* Bail to avoid error */
		if ( typeof ( tinyMCE ) === 'undefined' ) {
			return;
		}

		if ( 'tmce' === this.mode ) {
			switchEditors.go( 'bbp_reply_content', 'tmce' );

		} else if ( 'html' === this.mode ) {
			switchEditors.go( 'bbp_reply_content', 'html' );
		}
	}
};
