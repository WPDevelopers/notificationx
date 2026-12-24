import { __ } from '@wordpress/i18n';
import React, { useEffect, useState } from 'react'
import { CreateNx } from '.';
import { BuilderProvider, useBuilder } from 'quickbuilder';
import { isArray } from 'quickbuilder';
import { Instructions, WrapperWithLoader } from '../../components';
import DashboardHeader from '../Dashboard/DashboardHeader';
import { builderLogoVars } from '../../components/builderLogos';
import nxHelper from '../../core/functions';
import { toPositiveInt } from '../listParams';
import withDocumentTitle from '../../core/withDocumentTitle';
import { useNotificationXContext } from '../../hooks';

const AddNewNotification = (props) => {
    const builderTabs = { ...notificationxTabs };
    delete builderTabs.settings;
    const builder = useBuilder(builderTabs);
    const [title, setTitle] = useState('')
    const [isLoading, setIsLoading] = useState(false);
    const notificationxContext = useNotificationXContext();

    useEffect(() => {
        if(builder?.createRedirect){
            // user don't have permission.
            notificationxContext.setRedirect({
                page  : `nx-admin`,
            });
            return;
        }

        if (notificationxContext.getOptions('refresh')) {
            nxHelper.get('builder').then((res: any) => {
                if (isArray(res?.tabs) && res?.tabs.length > 0) {
                    builder.setFormField(null, res?.tabs);
                }
            });
        }


        const duplicateID = toPositiveInt(props?.location?.state?._id, null);
        if (props?.location?.state?.duplicate && duplicateID) {
            const ID = duplicateID;
            setIsLoading(true);
            nxHelper.get(`nx/${ID}`).then((res: any) => {
                if (res) {
                    // res.id = null;
                    delete res.id;
                    delete res.nx_id;
                    res.nx_id = null;
                    res.enabled = notificationxContext?.is_pro_active ? true : false;
                    builder.setValues(res);
                    builder.setSavedValues(res);
                    builder.setActiveTab(res?.currentTab);
                    // translators: Postfix for notice created by duplicate button.
                    setTitle(res?.title + __(" - Copy", 'notificationx'));
                    setIsLoading(false);
                }
            })
        }
        
    }, []);

    useEffect(() => {
      // Preset the type/source. Prefer URL query params so the builder can be
      // opened fresh in a new tab (e.g. the Setup Wizard "Configure" buttons);
      // otherwise fall back to the in-app redirect state (Dashboard flow).
      const params  = new URLSearchParams( window.location.search );
      const urlType = params.get( 'type' );
      if ( urlType ) {
        const values: { type: string; source?: string } = { type: urlType };
        const urlSource = params.get( 'source' );
        if ( urlSource ) {
          values.source = urlSource;
        }
        builder.setValues( values );
      } else if ( notificationxContext?.state?.redirect?.state?.type ) {
        builder.setValues( { type: notificationxContext?.state?.redirect?.state?.type, source : notificationxContext?.state?.redirect?.state?.source } );
      }
    }, [])
        

    return (
        <BuilderProvider value={builder}>
            <div className="nx-builder-page" style={builderLogoVars(notificationxContext?.assets?.admin)}>
                <div className="nx-dash nx-dash--header-only">
                    <DashboardHeader context={notificationxContext} sidebarPage="nx-edit" showActions={false} />
                </div>
                <WrapperWithLoader isLoading={isLoading}>
                    <CreateNx setIsLoading={setIsLoading} title={title} setTitle={setTitle} />
                </WrapperWithLoader>
                {/* Fixed to the bottom of the screen; outside the wrapper, whose
                    `container` would otherwise anchor it. */}
                {!isLoading && <Instructions />}
            </div>
        </BuilderProvider>
    )
}

export default withDocumentTitle(AddNewNotification, __('Add New', 'notificationx'));
