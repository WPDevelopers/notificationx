import React from "react";
import ReactDOM from "react-dom";
import { addFilter } from '@wordpress/hooks'
import NotificationX from "./notificationx/index";
import Loader from "./notificationx/components/Loader";
import Field from "./notificationx/fields/Field";
import 'quickbuilder/dist/index.css';
import Modal from "./notificationx/fields/PreviewModal";

(function () {

    addFilter('nxpro_preloader', 'NotificationX', (ProContent, isLoading) => {
        return isLoading ? <Loader /> : ProContent;
    })

    addFilter('custom_field', 'NotificationX', Field);
    // addFilter('wprf_tab_content_heading', 'NotificationX', (props) => {

    //     return <Modal {...props} ></Modal>;
    // });

    ReactDOM.render(
        <NotificationX />,
        document.getElementById("notificationx")
    );
})();
