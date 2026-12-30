import React, { useCallback, useEffect, useState } from 'react'
import { useHistory } from 'react-router-dom';
import { useBuilderContext, FormBuilder } from 'quickbuilder';
import nxHelper, { proAlert } from '../../core/functions';
import { DocIcon } from '../../icons';
import DashboardHeader from '../Dashboard/DashboardHeader';
import Docs from '../Dashboard/Docs';
import NxIcon from '../../components/NxIcon';
import { useNotificationXContext } from '../../hooks';
import nxToast, { ToastAlert } from "../../core/ToasterMsg";
import { __ } from '@wordpress/i18n';


const SettingsInner = (props) => {
    const builder = useBuilderContext();
    const notificationxContext = useNotificationXContext();
    const [Location, setLocation] = useState(location.search);
    const [activeTab, setActiveTab] = useState('');

    let history = useHistory();
    history.listen(() => {
        setLocation(location.search);
    });

    useEffect(() => {
        const qTab = nxHelper.getParam('tab');
        if (qTab) {
            builder.setActiveTab(qTab);
        }
        props?.setIsLoading(false);
    }, [Location])

    useEffect(() => {
        const tab = builder.config.active;
        notificationxContext.setRedirect({
            page: `nx-settings`,
            tab: tab,
            keepHash: true,
        });
        if (location.hash) {
            setTimeout(() => {
                var element = document.getElementById(location.hash.replace('#', ''));
                if (element) {
                    element.scrollIntoView({ behavior: 'smooth' });
                }
            }, 1000);
        }
        setActiveTab(tab);
    }, [builder.config.active]);

    useEffect(() => {
        notificationxContext.setOptions('refresh', true);
        if (builder?.settingsRedirect) {
            // user don't have permission.
            notificationxContext.setRedirect({
                page: `nx-admin`,
            });
        }
        document.body.addEventListener('click', function (e) {
            // @ts-ignore 
            const link = e.target.closest(
                '.nx-settings-form-wrapper .wprf-tab-content-wrapper #tab-general .wprf-control-wrapper .wprf-control-label a'
            );
            if (!link) return;
            e.preventDefault();
            e.stopImmediatePropagation();
            window.location.assign(link.href);
        }, true);
    }, [])


    builder.submit.onSubmit = useCallback(
        (event, context) => {
            context.setSubmitting(true);
            nxHelper.post('settings', { ...context.values, xss_code: null }).then((res: any) => {
                if (res?.success) {
                    nxToast.info(__(`Changes Saved Successfully.`, 'notificationx'));
                }
                else {
                    throw new Error(__("Something went wrong.", 'notificationx'));
                }
            }).catch(err => {
                nxToast.error(__(`Oops, Something went wrong. Please try again.`, 'notificationx'));
            })
        },
        [],
    );

    useEffect(() => {
        // addFilter('notificationx_header', 'notificationx', (version) => {
        //     return <>
        //         {version}
        //         <span>Notification Pro: <strong>2.0.0</strong></span>
        //     </>
        // })
        builder.registerIcons('link', <DocIcon />);
        builder.registerAlert('pro_alert', proAlert);
        builder.registerAlert('toast', ToastAlert);
    }, []);

    const isPro = !!(builder?.is_pro_active || notificationxContext?.is_pro_active);

    // Same header as the Dashboard. The form keeps the `.nx-settings` >
    // `.nx-settings-content` > `.nx-settings-form-wrapper` classes: Pro styles
    // its License tab through them. `.nx-builder-page` and `.nx-admin-content`
    // give the fields the builder's look (scss/nx_new/_settings_page.scss).
    return (
        <div className="nx-builder-page nx-settings-page">
            <div className="nx-dash nx-dash--header-only">
                <DashboardHeader context={notificationxContext} sidebarPage="nx-settings" />
            </div>
            <div className="nx-settings-head">
                <h2 className="nx-settings-head__title">{__('Settings', 'notificationx')}</h2>
                <p className="nx-settings-head__subtitle">
                    {__('Turn modules on or off and choose how NotificationX works on your site.', 'notificationx')}
                </p>
            </div>
            <div className="nx-settings">
                <div className="nx-settings-content">
                    <div className={`nx-admin-content nx-settings-form-wrapper ${activeTab}`}>
                        <FormBuilder {...builder} useQuery={true} />
                        {!isPro && (
                            <aside className="nx-settings-upsell" aria-labelledby="nx-settings-upsell-title">
                                <span className="nx-settings-upsell__icon">
                                    <NxIcon name="crown" size={18} strokeWidth={2} />
                                </span>
                                <h3 id="nx-settings-upsell-title" className="nx-settings-upsell__title">
                                    {__('Get NotificationX Pro', 'notificationx')}
                                </h3>
                                <p className="nx-settings-upsell__text">
                                    {__('Advanced analytics, role management, more integrations and Pro themes.', 'notificationx')}
                                </p>
                                <a
                                    className="nx-settings-upsell__button"
                                    href="https://notificationx.com/#pricing"
                                    target="_blank"
                                    rel="nofollow noopener noreferrer"
                                >
                                    {__('Upgrade to Pro', 'notificationx')}
                                </a>
                            </aside>
                        )}
                    </div>
                </div>
            </div>
            <div className="nx-dash nx-dash--header-only nx-settings-help">
                <Docs props={null} context={null} />
            </div>
        </div>
    )
}
export default SettingsInner;