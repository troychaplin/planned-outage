/**
 * WordPress dependencies
 */
import {
	BaseControl,
	Button,
	DateTimePicker,
	Dropdown,
	Flex,
	FlexItem,
} from '@wordpress/components';
import { getSettings } from '@wordpress/date';
import { useInstanceId } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';

/**
 * Whether the site time format uses a 12-hour clock (same check as the
 * post schedule panel in the editor).
 *
 * @return {boolean} True for 12-hour formats.
 */
function usesTwelveHourClock() {
	return /a(?!\\)/i.test(
		getSettings()
			.formats.time.toLowerCase()
			.replace( /\\\\/g, '' )
			.split( '' )
			.reverse()
			.join( '' )
	);
}

/**
 * A date/time field that opens a DateTimePicker in a popover.
 *
 * Values are site-local "floating" strings (Y-m-d\TH:i[:s]); the server
 * converts them to and from UTC.
 *
 * @param {Object}                  props
 * @param {string}                  props.label    Field label.
 * @param {string}                  props.value    Site-local value, or '' when unset.
 * @param {string}                  props.display  Formatted saved value, shown on the toggle.
 * @param {(value: string) => void} props.onChange Receives the new site-local value or ''.
 * @param {string}                  [props.error]  Validation message.
 */
export default function DateField( {
	label,
	value,
	display,
	onChange,
	error,
} ) {
	const id = useInstanceId( DateField, 'pobt-date-field' );

	let toggleLabel = __( 'Set date and time', 'planned-outage' );
	if ( value ) {
		toggleLabel = display || value.replace( 'T', ' ' ).slice( 0, 16 );
	}

	return (
		<BaseControl
			__nextHasNoMarginBottom
			id={ id }
			label={ label }
			help={ error }
			className={ error ? 'pobt-has-error' : undefined }
		>
			<Flex justify="flex-start" gap={ 2 }>
				<FlexItem>
					<Dropdown
						popoverProps={ { placement: 'bottom-start' } }
						renderToggle={ ( { isOpen, onToggle } ) => (
							<Button
								id={ id }
								__next40pxDefaultSize
								variant="secondary"
								onClick={ onToggle }
								aria-expanded={ isOpen }
							>
								{ toggleLabel }
							</Button>
						) }
						renderContent={ () => (
							<div className="pobt-date-picker">
								<DateTimePicker
									currentDate={ value || undefined }
									onChange={ ( next ) =>
										onChange( next || '' )
									}
									is12Hour={ usesTwelveHourClock() }
								/>
							</div>
						) }
					/>
				</FlexItem>
				{ value && (
					<FlexItem>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							isDestructive
							onClick={ () => onChange( '' ) }
						>
							{ __( 'Clear', 'planned-outage' ) }
						</Button>
					</FlexItem>
				) }
			</Flex>
		</BaseControl>
	);
}
