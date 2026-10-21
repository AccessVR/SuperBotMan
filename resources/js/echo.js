import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { client } from './utils'

// The widget lives in its own iframe (and the console in its own tab),
// so the host page's Echo instance (if any) is out of reach — build our
// own connection when the host supplies one via config.activity.echo
// (public key + host only; auth rides the same-origin /broadcasting/auth).
//
// Channel auth goes through client(), the same request path as every
// chat call, so it carries the same identity: session cookies in the
// app, the visitor token in an offsite embed. Pusher's own auth request
// sends only cookies, and an embedded visitor's conversation belongs to
// their token, not to whoever the cookies name — so it was refused.
export const connectEcho = (config) => {
    const echoConfig = config.activity?.echo
    if (echoConfig?.key && !window.Echo) {
        window.Pusher = Pusher
        window.Echo = new Echo({
            broadcaster: echoConfig.broadcaster || 'reverb',
            key: echoConfig.key,
            wsHost: echoConfig.host,
            wsPort: echoConfig.port ?? 443,
            wssPort: echoConfig.port ?? 443,
            forceTLS: (echoConfig.scheme ?? 'https') === 'https',
            enabledTransports: ['ws', 'wss'],
            channelAuthorization: {
                customHandler: ({ socketId, channelName }, callback) => {
                    client().post('/broadcasting/auth', {
                        socket_id: socketId,
                        channel_name: channelName,
                    })
                        .then(response => callback(null, response.data))
                        .catch(error => callback(error, null))
                },
            },
        })
    }
}
