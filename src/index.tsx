import './styles.css';
import { definePterodactylExtension, type ScreenContext } from '@pterodactyl/sdk';
import { useWriter } from './api';
import { Bar, OnServer, SignIn, StatusLink } from './Line';
import { named } from './named';

const writes = ({ user }: ScreenContext) => useWriter() && !user.rootAdmin;

export default definePterodactylExtension({
    setup({ slots, screens }) {
        slots.register('nav.items.before', Bar);
        slots.register('dashboard.serverRow.name.after', OnServer);
        slots.register('auth.login.before', SignIn);
        slots.register('auth.login.after', StatusLink);
        screens.register('news', named(() => import('./NewsPage')));
        // Administrators have the same in the admin area.
        screens.register('desk', named(() => import('./desk/Desk')), { visible: writes });
        screens.register('desk-note', named(() => import('./desk/Editor')), { visible: writes });
        screens.register('admin', named(() => import('./desk/Admin')));
        screens.register('admin-note', named(() => import('./desk/Editor')));
    },
});
