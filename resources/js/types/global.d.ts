import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            shop: { name: string } | null;
            locale: 'en' | 'bn';
            translations: Record<string, string>;
            alertCount: number;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
