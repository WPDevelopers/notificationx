import { __ } from '@wordpress/i18n';
import React, { useEffect, useState } from 'react'
import { EditNx } from '.';
import { BuilderProvider, useBuilder } from 'quickbuilder';
import { Instructions, WrapperWithLoader } from '../../components';
import DashboardHeader from '../Dashboard/DashboardHeader';
import { builderLogoVars } from '../../components/builderLogos';
import nxHelper from '../../core/functions';
import { toPositiveInt } from '../listParams';
import withDocumentTitle from '../../core/withDocumentTitle';
import { useNotificationXContext } from '../../hooks';
import Notice from './Notice';

const LINKABLE_TABS = ['source_tab', 'design_tab', 'content_tab', 'display_tab', 'customize_tab'];

const EditNotification = (props) => {
    const builderTabs = { ...notificationxTabs };
    delete builderTabs.settings;
    const builder = useBuilder(builderTabs);
    const notificationxContext = useNotificationXContext();

    const [title, setTitle] = useState<string>('')
    const [isUpdated, setIsUpdated] = useState('')
    const [isLoading, setIsLoading] = useState(true);
    // Saved type is not registered (Pro missing or outdated, module off). The
    // builder would show it as another type, and Update would save that.
    const [typeUnavailable, setTypeUnavailable] = useState(false);

    const isEdit = !!props?.match?.params?.edit;
    // A whole number from the page address, else null.
    const ID = isEdit ? toPositiveInt(props?.match?.params?.edit, null) : null;


    useEffect(() => {
        if (ID === null) {
            // An id that is not a whole number opens the list, like an id
            // that does not exist; no id opens Add New.
            notificationxContext.setRedirect({
                page  : isEdit ? `nx-admin` : `nx-edit`,
            });
            return;
        }

        if (props?.location?.state?.published) {
            setIsUpdated('published');
        }

        nxHelper.get(`nx/${ID}`).then((res: any) => {
            if (res) {
                builder.setValues(res);
                builder.setSavedValues(res);
                let currentTab = res?.currentTab;
                if (currentTab == 'finalize_tab') {
                    currentTab = 'source_tab';
                }
                // "Why isn't it showing?" links open the tab that has the fix.
                const linkedTab = new URLSearchParams(props?.location?.search ?? window.location.search).get('tab');
                if (linkedTab && LINKABLE_TABS.includes(linkedTab)) {
                    currentTab = linkedTab;
                }
                builder.setActiveTab(currentTab || 'source_tab');
                setTitle(res?.title);
                setTypeUnavailable(!!res?.type_unavailable);
                setIsLoading(false);
            } else {
                // If response is not valid than redirect to all.
                notificationxContext.setRedirect({
                    page  : `nx-admin`,
                });
            }
        })
    }, [])

    useEffect(() => {
        if (isUpdated) {
            setTimeout(() => {
                setIsUpdated('');
            }, 5000)
        }
    }, [isUpdated])

    return (
        <BuilderProvider value={builder}>
            <div className="nx-builder-page" style={builderLogoVars(notificationxContext?.assets?.admin)}>
                <div className="nx-dash nx-dash--header-only">
                    {/* Editing belongs to "All NotificationX" in the WordPress menu. */}
                    <DashboardHeader context={notificationxContext} sidebarPage="nx-admin" showActions={false} />
                </div>
                {isUpdated === 'saved' && !isLoading && <Notice message={__("Successfully Updated.", 'notificationx')} />}
                {isUpdated === 'published' && !isLoading && <Notice message={__("Successfully Created.", 'notificationx')} />}
                {typeUnavailable && !isLoading && <Notice type="error" message={__("This notification type is not available on this site, so this notification cannot be edited. Install or update NotificationX Pro, or turn on the module this notification uses, then open it again.", 'notificationx')} />}
                <WrapperWithLoader isLoading={isLoading}>
                    <EditNx id={ID} typeUnavailable={typeUnavailable} setIsUpdated={setIsUpdated} setIsLoading={setIsLoading} title={title} setTitle={setTitle} />
                </WrapperWithLoader>
                {/* Fixed to the bottom of the screen; outside the wrapper, whose
                    `container` would otherwise anchor it. */}
                {!isLoading && <Instructions />}
            </div>
        </BuilderProvider>
    )
}

export default withDocumentTitle(EditNotification, __("Edit", 'notificationx'));
