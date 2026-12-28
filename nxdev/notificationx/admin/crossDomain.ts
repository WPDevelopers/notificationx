/**
 * Which list of the Cross Domain Notice snippet a notification belongs in.
 *
 * The `notice` request only shows a bar that is listed under `pressbar`.
 *
 * @param  item
 * @param  id
 */
export const crossDomainIds = ( item: any, id: number ): { [key: string]: number[] } => {
	if ( item?.source === 'press_bar' ) {
		return { pressbar: [ id ] };
	}
	if ( item?.source === 'popup_notification' ) {
		return { popup: [ id ] };
	}
	return item?.global_queue ? { global: [ id ] } : { active: [ id ] };
};
