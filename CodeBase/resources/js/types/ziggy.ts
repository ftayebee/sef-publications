import { Config, RouteParams } from 'ziggy-js';

declare global {
    function route(): Config;
    // Ziggy also accepts a bare id (or model) for single-parameter routes.
    function route(name: string, params?: RouteParams<typeof name> | number | string | undefined, absolute?: boolean): string;
}

declare module '@vue/runtime-core' {
    interface ComponentCustomProperties {
        route: typeof route;
    }
}
