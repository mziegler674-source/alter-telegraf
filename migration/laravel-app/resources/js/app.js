// Kleine Interaktionen (Ladezustand, Aufklappen, Dialoge) ueber Alpine.js.
// Verbindliche Logik - Preise, Verfuegbarkeit, Berechtigungen - liegt
// ausschliesslich im Backend.
import Alpine from 'alpinejs';

import { fruehstueckGalerie, fruehstueckSlideshow } from './fruehstueck';
import { reservationWidget } from './reservation';
import { bookingPage } from './booking';
import { adminDailyMenu, adminDashboard, adminReservations } from './admin/restaurant';
import { adminCards, cardUpload } from './admin/cards';
import { menuEditor } from './admin/menu-editor';
import { hotelSettings, logoutButton } from './admin/hotel-settings';
import { roomTypesPage } from './admin/room-types';
import { roomsPage } from './admin/rooms';
import { amenitiesPage } from './admin/amenities';
import { roomImagesPage } from './admin/room-images';
import { pricesPage } from './admin/prices';
import { rateCalendarPage } from './admin/rate-calendar';
import { cancellationPage } from './admin/cancellation';
import { promotionsPage } from './admin/promotions';
import { bookingsPage, detailModal } from './admin/bookings';
import { guestsPage } from './admin/guests';
import { calendarPage } from './admin/calendar';
import { channelsPage } from './admin/channels';

Alpine.data('fruehstueckSlideshow', fruehstueckSlideshow);
Alpine.data('fruehstueckGalerie', fruehstueckGalerie);
Alpine.data('reservationWidget', reservationWidget);
Alpine.data('bookingPage', bookingPage);
Alpine.data('adminDashboard', adminDashboard);
Alpine.data('adminReservations', adminReservations);
Alpine.data('adminDailyMenu', adminDailyMenu);
Alpine.data('adminCards', adminCards);
Alpine.data('cardUpload', cardUpload);
Alpine.data('menuEditor', menuEditor);
Alpine.data('hotelSettings', hotelSettings);
Alpine.data('logoutButton', logoutButton);
Alpine.data('roomTypesPage', roomTypesPage);
Alpine.data('roomsPage', roomsPage);
Alpine.data('amenitiesPage', amenitiesPage);
Alpine.data('roomImagesPage', roomImagesPage);
Alpine.data('pricesPage', pricesPage);
Alpine.data('rateCalendarPage', rateCalendarPage);
Alpine.data('cancellationPage', cancellationPage);
Alpine.data('promotionsPage', promotionsPage);
Alpine.data('bookingsPage', bookingsPage);
Alpine.data('detailModal', detailModal);
Alpine.data('guestsPage', guestsPage);
Alpine.data('calendarPage', calendarPage);
Alpine.data('channelsPage', channelsPage);

// <template x-tn="ausdruck"></template> setzt einen reinen Textknoten
// direkt dahinter - fuer Text, der in der Quelle unmittelbar neben
// Elementen steht ("ab" 139,00 € "/ Nacht"), ohne zusaetzliches <span>.
Alpine.directive('tn', (el, { expression }, { evaluateLater, effect, cleanup }) => {
    const node = document.createTextNode('');
    el.after(node);
    const get = evaluateLater(expression);
    effect(() => get((value) => { node.nodeValue = value ?? ''; }));
    cleanup(() => node.remove());
});

window.Alpine = Alpine;
Alpine.start();
