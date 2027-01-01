/**
 * Counts installs for the makers of HashtagCMS. Two events: "Installer Opened" (the edition and version) and "Site
 * Installed" (these, and the site's name and address). The edition tells them from HashtagCMS Java's. Nothing else typed
 * into the form is sent, and no tracking script runs while the form is open.
 * HASHTAGCMS_INSTALL_TRACKING=false turns it off: the page then passes no settings, and nothing is sent.
 */
const AMPLITUDE_URL = 'https://api2.amplitude.com/2/httpapi';
const STORAGE_KEY = 'hashtagcms_installer';
const EDITION = 'php';
const DEFAULT_SITE_NAME = 'Hashtag CMS'; // from the seed: the form was left as it was

/** Tracking must never get in the way of the install. */
const quietly = (work) => {
    try {
        work();
    } catch (e) {
        // No storage, no fetch, a blocker: go on without tracking.
    }
};

/** A random id for this browser tab, so that an install is counted once and matched to its "Installer Opened". */
const visit = () => {
    let id = window.sessionStorage.getItem(STORAGE_KEY);
    const isNew = !id;
    if (isNew) {
        id = 'install-' + Array.from(window.crypto.getRandomValues(new Uint32Array(4)), (n) => n.toString(36)).join('');
        window.sessionStorage.setItem(STORAGE_KEY, id);
    }

    return { id, isNew };
};

const sendToAmplitude = (key, deviceId, name, properties) => {
    window.fetch(AMPLITUDE_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'omit',
        keepalive: true,
        body: JSON.stringify({
            api_key: key,
            events: [{ event_type: name, device_id: deviceId, insert_id: `${deviceId}-${name}`, event_properties: properties }],
        }),
    }).catch(() => {});
};

const sendToGoogle = (id, name, properties) => {
    window.dataLayer = window.dataLayer || [];
    function gtag() { window.dataLayer.push(arguments); }
    gtag('js', new Date());
    gtag('config', id, { send_page_view: false });
    gtag('event', name, properties);

    const script = document.createElement('script');
    script.async = true;
    script.src = `https://www.googletagmanager.com/gtag/js?id=${id}`;
    document.head.appendChild(script);
};

/**
 * A developer's own machine or network, as far as the address tells: no dot in the name, a name that is never public, a
 * private IP address, or a port (public sites rarely have one).
 */
export const isLocal = ({ hostname, port }) => port !== ''
    || !hostname.includes('.')
    || /\.(local|localhost|test|internal|lan)$/i.test(hostname)
    || /^(127|10|192\.168|172\.(1[6-9]|2\d|3[01]))\.[\d.]+$/.test(hostname);

export const trackOpened = (settings) => settings && quietly(() => {
    const { id, isNew } = visit();
    if (isNew) {
        sendToAmplitude(settings.amplitude, id, 'Installer Opened', { edition: EDITION, version: settings.version });
    }
});

export const trackInstalled = (settings, siteName) => {
    if (!settings) {
        return;
    }
    const properties = {
        site_name: window.location.origin,
        is_local: isLocal(window.location),
        edition: EDITION,
        version: settings.version,
    };
    if (siteName && siteName !== DEFAULT_SITE_NAME) {
        properties.display_name = siteName;
    }
    quietly(() => sendToAmplitude(settings.amplitude, visit().id, 'Site Installed', properties));
    quietly(() => sendToGoogle(settings.google, 'site_installed', properties));
};
