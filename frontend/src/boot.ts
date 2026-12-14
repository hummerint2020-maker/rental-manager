/** Data the WordPress app shell (templates/app.php) puts on window.RentalManager before the bundle loads. */
export type Boot = {
  basePath: string;
  restRoot: string;
  nonce: string;
  nonceUrl: string;
  signedIn: boolean;
  locale: string;
};

declare global {
  interface Window {
    RentalManager?: Partial<Boot>;
  }
}

const given = typeof window === 'undefined' ? {} : (window.RentalManager ?? {});

// The fallbacks serve `npm run dev` and the preview build, which have no WordPress shell.
export const boot: Boot = {
  basePath: given.basePath ?? '/app/',
  restRoot: given.restRoot ?? '/wp-json/rental-manager/v1/',
  nonce: given.nonce ?? '',
  nonceUrl: given.nonceUrl ?? '/wp-admin/admin-ajax.php?action=rm_rest_nonce',
  signedIn: given.signedIn ?? false,
  locale: given.locale ?? 'ar',
};
