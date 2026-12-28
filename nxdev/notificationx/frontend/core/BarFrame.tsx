import { __ } from '@wordpress/i18n';
import React, { useEffect, useRef, useState } from 'react';

/** Longest wait for the frame's page (ms). */
export const BAR_FRAME_TIMEOUT = 8000;

/** Wait for the frame's message once it has loaded something (ms). */
const BAR_FRAME_GRACE = 1000;

/** Tallest a design may make the frame, so a design sized by it cannot grow forever (px). */
const BAR_FRAME_MAX_HEIGHT = 2000;

/**
 * Whether this page belongs to another site than the notifications, as with a
 * Cross Domain Notice. A page of the site itself has `notificationxPublic`,
 * which WordPress prints with the runtime; newer snippets say `cross`.
 *
 * @param  config
 */
export const isOtherSite = ( config: any ): boolean => {
	const host = ( value: string ) => value.replace( /^www\./, '' );
	try {
		const root = new URL( config?.rest?.root, window.location.href );
		return host( root.host ) !== host( window.location.host ) &&
            ( !! config.cross || ! ( window as any ).notificationxPublic );
	} catch ( e ) {
		return false;
	}
};

type BarFrameProps = {
    src: string;
    onReady: () => void;
    /** The page is empty, did not load or was refused, for example by an X-Frame-Options header. */
    onFail: () => void;
    onHeight: ( height: number ) => void;
    onClick: ( link: { click?: boolean; accept?: boolean; hash?: string } ) => void;
};

/**
 * A custom bar's design (block editor or Elementor) on another site.
 *
 * The design needs the styles and scripts of the site it was made on, so that
 * site serves it as a page of its own (PressBar::bar_frame_setup() in PHP),
 * which reports its height and clicks.
 *
 * @param  root0
 * @param  root0.src
 */
const BarFrame = ( { src, ...callbacks }: BarFrameProps ) => {
	const frame = useRef<HTMLIFrameElement>( null );
	const latest = useRef( callbacks );
	latest.current = callbacks;
	const [ height, setHeight ] = useState( 0 );

	useEffect( () => {
		let settled = false;
		let grace = null;
		const settle = ( callback: () => void ) => {
			if ( settled ) {
				return;
			}
			settled = true;
			clearTimeout( timer );
			clearTimeout( grace );
			callback();
		};
		const fail = () => settle( () => latest.current.onFail() );
		const timer = setTimeout( fail, BAR_FRAME_TIMEOUT );

		const onMessage = ( event: MessageEvent ) => {
			const message = event.data;
			if ( ! frame.current || event.source !== frame.current.contentWindow || message?.type !== 'nx-bar-frame' ) {
				return;
			}
			if ( typeof message.height === 'number' && message.height >= 0 ) {
				const next = Math.min( message.height, BAR_FRAME_MAX_HEIGHT );
				setHeight( next );
				latest.current.onHeight( next );
				if ( message.ready ) {
					settle( () => message.height > 0 ? latest.current.onReady() : latest.current.onFail() );
				}
				return;
			}
			latest.current.onClick( message );
		};
		// A refused page fires `load` too, but never sends a message.
		const onLoad = () => {
			clearTimeout( grace );
			grace = setTimeout( fail, BAR_FRAME_GRACE );
		};
		const element = frame.current;
		window.addEventListener( 'message', onMessage );
		element.addEventListener( 'load', onLoad );
		// Set here, so nothing is missed before the listeners are in place.
		element.src = src;
		return () => {
			settled = true;
			clearTimeout( timer );
			clearTimeout( grace );
			window.removeEventListener( 'message', onMessage );
			element.removeEventListener( 'load', onLoad );
		};
	}, [ src ] );

	return (
		<iframe
			ref={ frame }
			className="nx-bar-frame"
			title={ __( 'Notification Bar', 'notificationx' ) }
			scrolling="no"
			style={ { display: 'block', width: '100%', maxWidth: 'none', height, margin: 0, padding: 0, border: 0, background: 'transparent', colorScheme: 'light' } as React.CSSProperties }
		/>
	);
};

export default BarFrame;
