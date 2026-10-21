// Frame-side theming. The host page's widget.js decides whether the
// widget is light or dark (fixed value, a dark class on the host <html>,
// or the OS preference) and tells the frames — as a ?theme= query on the
// boot URL, then as `super-botman.widget.theme` messages when the host
// flips at runtime. Each frame applies the decision here: toggle the
// sbm-dark class that flips every --sbm-* token, and lay the host's
// palette overrides for that theme over the defaults.

// Build an applier bound to one document and one widget config.
export const createThemeApplier = (config, doc = document) => {
    const root = doc.documentElement

    return (dark) => {
        root.classList.toggle('sbm-dark', !!dark)

        // Clear any previously applied overrides so switching themes never
        // leaks the other theme's values through.
        Array.from(root.style)
            .filter((property) => property.indexOf('--sbm-') === 0)
            .forEach((property) => root.style.removeProperty(property))

        // mainColor and linkColor predate theming and stay the source of
        // the header/action surface and link styling unless the palette
        // overrides them (palette token: link-color).
        if (config.mainColor) {
            root.style.setProperty('--sbm-main', config.mainColor)
        }
        if (config.linkColor) {
            root.style.setProperty('--sbm-link-color', config.linkColor)
        }
        root.style.setProperty('--sbm-link-decoration', config.linkUnderline === false ? 'none' : 'underline')

        const palette = (config.palette && config.palette[dark ? 'dark' : 'light']) || {}

        Object.entries(palette).forEach(([token, value]) => {
            root.style.setProperty('--sbm-' + token, String(value))
        })
    }
}

// The theme a frame boots in. The host's widget.js passes its resolved
// theme as ?theme=; a frame loaded standalone (the console, a direct
// link) falls back to the config: a fixed 'dark'/'light' is honored, and
// both host-following modes ('class', 'media') read the OS preference —
// there is no host document to follow.
export const resolveBootDark = (config, win = window) => {
    const fromQuery = new URLSearchParams(win.location.search).get('theme')

    if (fromQuery === 'dark' || fromQuery === 'light') {
        return fromQuery === 'dark'
    }

    if (config.theme === 'dark' || config.theme === 'light') {
        return config.theme === 'dark'
    }

    if (config.theme === 'class' || config.theme === 'media') {
        return win.matchMedia('(prefers-color-scheme: dark)').matches
    }

    return false
}

// Wire a frame to follow the host's runtime theme flips. Origin-checked
// the same way the chat frame checks every other host message.
export const followThemeMessages = (apply, expectedOrigin, win = window) => {
    win.addEventListener('message', (event) => {
        if (event.origin !== expectedOrigin) {
            return
        }

        if (event.data?.method === 'super-botman.widget.theme') {
            apply(!!event.data.params?.dark)
        }
    })
}
