import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import Layout from './Components/Layout';

const pages = import.meta.glob('./Pages/**/*.jsx');

createInertiaApp({
    title: (title) => (title ? `${title} · Leviosa Boost CRM` : 'Leviosa Boost CRM'),
    progress: { color: '#10604c', showSpinner: false },
    async resolve(name) {
        const { default: page } = await pages[`./Pages/${name}.jsx`]();
        if (!['Login', 'Error'].includes(name)) page.layout = (screen) => <Layout>{screen}</Layout>;
        return page;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
