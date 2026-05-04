import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

// Get key from Blade or from build-time env
const pusherKey = window?.Laravel?.pusherKey || import.meta.env.VITE_PUSHER_APP_KEY;

// Only initialize Echo if a key exists
if (pusherKey) {
  window.Echo = new Echo({
    broadcaster: 'pusher',
    key: pusherKey,
    wsHost: window?.Laravel?.pusherHost || import.meta.env.VITE_PUSHER_HOST || window.location.hostname,
    wsPort: window?.Laravel?.pusherPort || import.meta.env.VITE_PUSHER_PORT || 6001,
    wssPort: window?.Laravel?.pusherPort || import.meta.env.VITE_PUSHER_PORT || 6001,
    forceTLS: false,
    disableStats: true,
    enabledTransports: ['ws', 'wss'],
  });

  console.log(' Echo initialized with Pusher.');
} else {
  console.warn(' No Pusher key found. Echo not initialized.');
}
