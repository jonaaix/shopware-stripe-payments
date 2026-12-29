const BOOKING_TIME_ZONE = 'Europe/Berlin';
const DAY = { day: '2-digit', month: '2-digit', year: 'numeric' };
const TIME = { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' };

const midnight = (day) => new Date(`${day}T00:00:00Z`);
const formatter = (options) => new Intl.DateTimeFormat(Shopware.Store.get('session').currentLocale, options);

export function addDays(day, count) {
    const moment = midnight(day);
    moment.setUTCDate(moment.getUTCDate() + count);

    return moment.toISOString().slice(0, 10);
}

export function formatDay(day) {
    return formatter({ ...DAY, timeZone: 'UTC' }).format(midnight(day));
}

export function formatPeriod({ firstDay, lastDay }) {
    return formatter({ ...DAY, timeZone: 'UTC' }).formatRange(midnight(firstDay), midnight(lastDay));
}

export function namePeriod({ firstDay, lastDay }) {
    const hasWholeMonths = firstDay.endsWith('-01') && addDays(lastDay, 1).endsWith('-01');

    return hasWholeMonths
        ? formatter({ month: 'long', year: 'numeric', timeZone: 'UTC' }).formatRange(midnight(firstDay), midnight(lastDay))
        : formatPeriod({ firstDay, lastDay });
}

// The whole DATEV dispatch runs on German time, so its times read the same in the settings, the log and the e-mail.
export function splitMoment(moment) {
    const date = new Date(moment);

    return {
        day: formatter({ ...DAY, timeZone: BOOKING_TIME_ZONE }).format(date),
        time: formatter({ ...TIME, timeZone: BOOKING_TIME_ZONE }).format(date),
    };
}

export function bookingClock() {
    return new Intl.DateTimeFormat('sv-SE', { ...DAY, ...TIME, timeZone: BOOKING_TIME_ZONE }).format(Date.now());
}
