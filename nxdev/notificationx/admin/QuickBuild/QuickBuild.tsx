import React, { useEffect } from 'react'
import { FormBuilder, useBuilderContext } from 'quickbuilder';
import { Content } from '../../components';
import { permissionAlert, proAlert } from '../../core/functions';
import { ToastAlert } from '../../core/ToasterMsg';
import { useNotificationXContext } from '../../hooks';

const QuickBuild = (props) => {
    const builderContext = useBuilderContext();
    const notificationxContext = useNotificationXContext();

    useEffect(() => {
        if(builderContext?.redirect){
            // user don't have permission.
            notificationxContext.setRedirect({
                page  : `nx-admin`,
            });
            return;
        }
        builderContext.registerAlert('pro_alert', proAlert);
        // Buttons with an `ajax` call (e.g. Exit Intent's Build With Gutenberg
        // Import) report their result through this, as in the full builder.
        builderContext.registerAlert('toast', ToastAlert);
        builderContext.registerAlert('has_permission_alert', permissionAlert);
    }, [])

    return (
        <div className="nx-quick-builder-wrapper">
            <Content>
                <FormBuilder {...builderContext} />
            </Content>
        </div>
    )
}

export default QuickBuild;