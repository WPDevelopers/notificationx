import React, { useState, useEffect } from "react";
import Toggle from "../components/Toggle";
import SingleNotificationAction from "./SingleNotificationAction";
import nxHelper, { getAlert, permissionAlert, proAlert } from "../core/functions";
import nxToast from "../core/ToasterMsg";
import { getIn } from 'quickbuilder';
import { sprintf, __ } from "@wordpress/i18n";
import NxIcon from "../components/NxIcon";
// @ts-ignore
import {
    __experimentalGetSettings,
    isInTheFuture,
    date,
} from "@wordpress/date";
import moment from "moment";
import { Link, NavLink } from "react-router-dom";
import { useNotificationXContext } from "../hooks";
import classNames from "classnames";

const SingleNotificationX = ({
    i,
    nx_id: id,
    title,
    getNotice,
    updateNotice,
    totalItems,
    setTotalItems,
    checked,
    // _checked,
    checkItem,
    setReload,
    ...item
}) => {    
    const builderContext = useNotificationXContext();
    const settings: any = __experimentalGetSettings();
    const updated_at = moment
        .utc(item?.updated_at)
        .utcOffset(+settings?.timezone?.offset); //
    const [loading, setLoading] = useState(false);
    const disabled =
        !builderContext.is_pro_active &&
        builderContext.is_pro_sources?.[item.source];
    const toggleStatus = (event: Event, enabled: string, props) => {
        if (loading) {
            return Promise.reject();
        }
        setLoading(true);
        return nxHelper
            .post("nx/" + id, {
                source: props.source,
                enabled,
                nx_id: id,
                update_status: true,
            }, { get_error: true } )
            .then((res:any) => {
                setLoading(false);
                if (res && 403 !== parseInt(res?.data?.status) ) {
                    if (enabled) {
                        setTotalItems((prev) => {
                            return {
                                ...prev,
                                enabled: Number(prev.enabled) + 1,
                                disabled: Number(prev.disabled) - 1,
                            };
                        });
                    } else {
                        setTotalItems((prev) => {
                            return {
                                ...prev,
                                enabled: Number(prev.enabled) - 1,
                                disabled: Number(prev.disabled) + 1,
                            };
                        });
                    }
                    updateNotice((prev) =>
                        prev.map((val) => {
                            if (parseInt(val.nx_id) === parseInt(id)) {
                                return { ...val, enabled: enabled };
                            }
                            return { ...val };
                        })
                    );
                    if (enabled) {
                        nxToast.enabled( __(`Notification Alert has been Enabled.`, "notificationx") );
                    }
                    else {
                        nxToast.disabled( __(`Notification Alert has been Disabled.`, "notificationx") );
                    }
                } else if(res === 0) {
                    const popup = getAlert(item?.type, builderContext);                    
                    proAlert(popup).fire();
                } else {
                    if ( 403 === parseInt(res?.data?.status) ) {
                        const popup = getAlert(item?.type, builderContext);
                        permissionAlert(popup).fire();
                    }else {
                        const popup = getAlert(item?.type, builderContext);                    
                        proAlert(popup).fire();
                    }
                }
                return res;
            })
            .catch((err) => {
                setLoading(false);
                nxToast.error( __(`Oops, Something went wrong. Please try again.`, "notificationx") );
            });
    };   

    // const [checked, setChecked] = useState(false);
    const onChecked = (e) => {
        checkItem(i);
        // setAllChecked(false);
    }
    // useEffect(() => {
    //     setChecked(_checked);
    // }, [_checked])

    const isOn = item.enabled === true || !!Number(item.enabled);
    const isScheduled = isInTheFuture(updated_at.format());
    const fullDate = date(settings?.formats?.datetime, updated_at, undefined);
    const editLink = { pathname: '/admin.php', search: `?page=nx-edit&id=${id}` };
    const isPopup = item?.source === 'popup_notification';

    return (
        <tr
            className={classNames({
                disabled: disabled,
            })}
        >
            <td className="nx-col-select">
                <div className="nx-item-selector">
                    <input type="checkbox" name={`check-${id}`} id={`check-${id}`} checked={checked || false} onChange={onChecked} />
                </div>
            </td>
            <td className="nx-col-preview">
                <Link className="nx-row-preview" to={editLink} tabIndex={-1} aria-hidden="true">
                    {item?.preview
                        ? <img src={item.preview} alt="" />
                        : <NxIcon name="bell" size={22} />}
                </Link>
            </td>
            <td className="nx-col-title">
                <div className="nx-row-name">
                    <div className="nx-admin-title">
                        <strong>
                            <Link to={editLink}>{title || id}</Link>
                        </strong>
                    </div>
                    <span className="nx-admin-type" title={item?.source_label}>
                        {item?.type_label || item?.source_label || item.type}
                    </span>
                    <div className="nx-admin-date" title={fullDate}>
                        <NxIcon name="clock" size={13} strokeWidth={2} />
                        <span>
                            {isScheduled
                                // translators: %s: date and time the notification is scheduled for.
                                ? sprintf(__("Scheduled for %s", "notificationx"), fullDate)
                                // translators: %s: how long ago the notification was published, e.g. "3 hours ago".
                                : sprintf(__("Published %s", "notificationx"), updated_at.fromNow())}
                        </span>
                    </div>
                </div>
            </td>
            <td className="nx-col-stats">
                <div className="nx-admin-stats">
                    {!isPopup && (
                        <>
                            <NavLink
                                className="nx-row-stat"
                                // translators: %s: Number of views for a Notification Alert.
                                title={sprintf(__("%s views", "notificationx"), (item?.views || 0))}
                                to={{
                                    pathname: '/admin.php',
                                    search  : "?page=nx-analytics&comparison=views&nx=" + id,
                                }}>
                                <span className="nx-row-stat__icon is-views"><NxIcon name="eye" size={14} strokeWidth={2} /></span>
                                <span className="nx-row-stat__body">
                                    <b>{item?.views || 0}</b>
                                    <span>{__("Views", "notificationx")}</span>
                                </span>
                            </NavLink>
                            <NavLink
                                className="nx-row-stat"
                                // translators: %s: Number of clicks for a Notification Alert.
                                title={sprintf(__("%s clicks", "notificationx"), (item?.clicks || 0))}
                                to={{
                                    pathname: '/admin.php',
                                    search  : "?page=nx-analytics&comparison=clicks&nx=" + id,
                                }}>
                                <span className="nx-row-stat__icon is-clicks"><NxIcon name="pointer" size={14} strokeWidth={2} /></span>
                                <span className="nx-row-stat__body">
                                    <b>{item?.clicks || 0}</b>
                                    <span>{__("Clicks", "notificationx")}</span>
                                </span>
                            </NavLink>
                        </>
                    )}
                    {isPopup && (
                        <NavLink
                            className="nx-row-stat"
                            to={{
                                pathname: '/admin.php',
                                search: `?page=nx-settings&tab=entries&notification_id=${id}`,
                            }}>
                            <span className="nx-row-stat__icon is-entries"><NxIcon name="inbox" size={14} strokeWidth={2} /></span>
                            <span className="nx-row-stat__body">
                                <b>{item?.entries || 0}</b>
                                <span>{__("Entries", "notificationx")}</span>
                            </span>
                        </NavLink>
                    )}
                </div>
            </td>
            <td className="nx-col-status">
                <div className="nx-row-status">
                    <span className={`nx-status-pill ${isOn ? 'is-on' : 'is-off'}`}>
                        {isOn ? __("On", "notificationx") : __("Off", "notificationx")}
                    </span>
                    <Toggle
                        id={id}
                        name="_nx_meta_active_check"
                        value={item.enabled}
                        source={item.source}
                        onChange={toggleStatus}
                    />
                </div>
            </td>
            <td className="nx-col-action">
                <div className="nx-row-actions">
                    <div className="nx-row-actions__buttons">
                        <Link className="nx-row-btn nx-row-btn--primary" to={editLink}>
                            {__("Customize", "notificationx")}
                        </Link>
                        {isPopup
                            ? <NavLink className="nx-row-btn" to={{ pathname: '/admin.php', search: `?page=nx-settings&tab=entries&notification_id=${id}` }}>
                                {__("Entries", "notificationx")}
                              </NavLink>
                            : <NavLink className="nx-row-btn" to={{ pathname: '/admin.php', search: "?page=nx-analytics&comparison=views&nx=" + id }}>
                                {__("Analytics", "notificationx")}
                              </NavLink>}
                    </div>
                    <SingleNotificationAction
                        getNotice={getNotice}
                        updateNotice={updateNotice}
                        id={id}
                        regenerate={item?.can_regenerate}
                        enabled={item.enabled}
                        setTotalItems={setTotalItems}
                        setReload={setReload}
                        {...item}
                    />
                </div>
            </td>
        </tr>
    );
};

export default SingleNotificationX;
