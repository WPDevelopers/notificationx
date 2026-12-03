import { __ } from '@wordpress/i18n';
import React from 'react'
import SingleNotificationX from './SingleNotificationX';

const NotificationXInner = ({ filteredNotice, setFilteredNotice, getNotice, updateNotice, totalItems, setTotalItems, checkAll, setCheckAll, setReload }) => {
    const selectAll = () => {
        const notices = filteredNotice.map((item, i) => {
            return {...item, checked: !checkAll};
        });
        setFilteredNotice(notices);
        setCheckAll(!checkAll);
    }

    const checkItem = (index) => {
        const notices = filteredNotice.map((item, i) => {
            if(index == i){
                return {...item, checked: !item?.checked};
            }
            return {...item};
        });        
        setFilteredNotice(notices);
    }

    // useEffect(() => {
    //     setNotices(filteredNotice);
    // }, [filteredNotice])



    return (
        <div className="nx-admin-items">
            <div className="nx-list-table-wrapper">
                <table className="notificationx-list nx-dash-table">
                    <thead>
                        <tr>
                        <td className="nx-col-select">
                            <div className="nx-all-selector"><input type="checkbox" checked={checkAll} onChange={selectAll} name="nx_all" id="" /></div>
                        </td>
                            <td className="nx-col-preview">{__("Preview", 'notificationx')}</td>
                            <td className="nx-col-title">{__("NotificationX Title", 'notificationx')}</td>
                            <td className="nx-col-stats">{__("Stats", 'notificationx')}</td>
                            <td className="nx-col-status">{__("Status", 'notificationx')}</td>
                            <td className="nx-col-action">{__("Action", 'notificationx')}</td>
                        </tr>
                    </thead>
                    <tbody>
                    {filteredNotice.map((item, i) => {
                        return <SingleNotificationX i={i} key={`nx-${item.nx_id}`} {...item} updateNotice={updateNotice} getNotice={getNotice} totalItems={totalItems} setTotalItems={setTotalItems} checkItem={checkItem} setReload={setReload} />
                    })}
                    </tbody>
                </table>
            </div>
        </div>
    )
}

export default NotificationXInner;
