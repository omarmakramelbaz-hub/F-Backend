'use strict';

// The dashboard knows a computer by one long-lived cookie (go_device): the owner approves each computer once. Signing
// in or out on the program clears the dashboard's stored data so no account carries over to the next person; that
// cookie names the computer, not the person, so it is put back, or every sign-in would ask the owner again.
const DEVICE_COOKIE = 'go_device';

/** Clears everything `session` stores, keeping the device cookie of `origin`. */
async function clearKeepingDevice(session, origin) {
  let kept = [];
  try { kept = await session.cookies.get({ url: origin, name: DEVICE_COOKIE }); } catch { /* nothing kept */ }
  await session.clearStorageData();
  for (const cookie of kept) {
    const value = { url: origin, name: cookie.name, value: cookie.value, path: cookie.path || '/', secure: !!cookie.secure,
      httpOnly: !!cookie.httpOnly };
    if (cookie.expirationDate) value.expirationDate = cookie.expirationDate;
    if (cookie.sameSite && cookie.sameSite !== 'unspecified') value.sameSite = cookie.sameSite;
    try { await session.cookies.set(value); } catch { /* the next visit asks for approval */ }
  }
  return kept.length;
}

module.exports = { DEVICE_COOKIE, clearKeepingDevice };
