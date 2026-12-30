import React from 'react';
import { Link } from 'react-router-dom';
import { listLinkSearch } from '../admin/listParams';

const NavLink = (props) => {
    return (<Link to={{
        pathname: '/admin.php',
        search: listLinkSearch({
            status: props?.status,
            perPage: props?.perPage,
            current: props?.current,
            s: props?.s,
        }),
    }}>{props.children}</Link>);
}

export default NavLink;
