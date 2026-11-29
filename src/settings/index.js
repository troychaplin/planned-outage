/**
 * WordPress dependencies
 */
import { createRoot } from '@wordpress/element';

/**
 * Internal dependencies
 */
import App from './app';
import './settings.scss';

const container = document.getElementById( 'pobt-settings' );

if ( container ) {
	createRoot( container ).render( <App /> );
}
