/**
 * Passkeys in the browser: converts the options of the server for the WebAuthn API
 * and the answer of the device back to JSON.
 */

/**
 * Tells whether the browser can use passkeys here (needs a secure context).
 *
 * @returns {boolean} True when WebAuthn is available.
 */
export function passkeysSupported() {
    return window.isSecureContext && typeof window.PublicKeyCredential === 'function'
        && typeof navigator.credentials?.create === 'function';
}

/**
 * Decodes base64url into bytes.
 *
 * @param {string} text base64url text.
 * @returns {ArrayBuffer} The bytes.
 */
function toBuffer(text) {
    const base64 = text.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(text.length / 4) * 4, '=');
    return Uint8Array.from(atob(base64), (char) => char.charCodeAt(0)).buffer;
}

/**
 * Encodes bytes as base64url.
 *
 * @param {ArrayBuffer} buffer The bytes.
 * @returns {string} base64url text.
 */
function toBase64Url(buffer) {
    return btoa(String.fromCharCode(...new Uint8Array(buffer))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

/**
 * Asks the device to create a passkey.
 *
 * @param {object} options Options of the server (`POST /me/passkeys/options`).
 * @returns {Promise<object>} The answer of the device as JSON for the server.
 */
export async function createPasskey(options) {
    const credential = await navigator.credentials.create({
        publicKey: {
            ...options,
            challenge: toBuffer(options.challenge),
            user: { ...options.user, id: toBuffer(options.user.id) },
            excludeCredentials: options.excludeCredentials.map((item) => ({ ...item, id: toBuffer(item.id) })),
        },
    });
    return {
        id: credential.id,
        rawId: toBase64Url(credential.rawId),
        type: credential.type,
        response: {
            clientDataJSON: toBase64Url(credential.response.clientDataJSON),
            attestationObject: toBase64Url(credential.response.attestationObject),
        },
    };
}

/**
 * Asks the device to sign in with one of its passkeys.
 *
 * @param {object} options Options of the server (`POST /auth/passkey/options`).
 * @returns {Promise<object>} The answer of the device as JSON for the server.
 */
export async function usePasskey(options) {
    const credential = await navigator.credentials.get({
        publicKey: { ...options, challenge: toBuffer(options.challenge) },
    });
    return {
        id: credential.id,
        rawId: toBase64Url(credential.rawId),
        type: credential.type,
        response: {
            clientDataJSON: toBase64Url(credential.response.clientDataJSON),
            authenticatorData: toBase64Url(credential.response.authenticatorData),
            signature: toBase64Url(credential.response.signature),
            userHandle: credential.response.userHandle ? toBase64Url(credential.response.userHandle) : null,
        },
    };
}
