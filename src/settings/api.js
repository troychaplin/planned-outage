/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';

const BASE = '/planned-outage/v1';

export const fetchSettings = () => apiFetch( { path: `${ BASE }/settings` } );

export const saveSettings = ( data ) =>
	apiFetch( { path: `${ BASE }/settings`, method: 'POST', data } );

export const regenerateBypass = () =>
	apiFetch( { path: `${ BASE }/bypass/regenerate`, method: 'POST' } );

export const resetTracking = () =>
	apiFetch( { path: `${ BASE }/tracking/reset`, method: 'POST' } );
