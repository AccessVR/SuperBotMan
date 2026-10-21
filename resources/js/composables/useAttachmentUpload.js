import { client } from '../utils'

const POLL_INTERVAL_MS = 2000

const wait = (ms) => new Promise(resolve => setTimeout(resolve, ms))

/**
 * Uploads a file the visitor attaches, before the message is sent. The
 * host's attachments endpoint (config.attachments.endpoint) issues an
 * upload URL, the file goes straight there, and the host reports when it is
 * ready — the composer holds Send until then, so a message only ever
 * carries an attachment the host can use.
 *
 * Every step checks the attachment is still the one in the composer: a
 * visitor who removes or replaces it mid-upload must not have the old
 * upload's progress, or its failure, written over what is there now.
 */
/**
 * The attachments config for the page the visitor is on: a page's own
 * setting wins over the widget-wide one, so a host can offer attachments to
 * one agent and not another.
 */
export const attachmentsConfig = (store) => {
    const page = store.state.config.pages?.find(page => page.id === store.state.page)

    return page?.attachments ?? store.state.config.attachments ?? null
}

export function useAttachmentUpload(store) {
    const endpoint = () => attachmentsConfig(store)?.endpoint

    let uploads = 0

    // Writes only while this upload is still the one in the composer, and
    // returns the merged attachment so the caller can keep going with it.
    const update = (key, changes) => {
        const attachment = store.state.input.attachment

        if (attachment?.key !== key) {
            return null
        }

        const next = { ...attachment, ...changes }
        store.commit('attachment', next)

        return next
    }

    const pollUntilSettled = async (key, attachment) => {
        while (attachment && !attachment.ready && !attachment.failed) {
            await wait(POLL_INTERVAL_MS)
            const { data } = await client().get(`${endpoint()}/${attachment.id}`)
            attachment = update(key, data)
        }
    }

    const attach = async (file) => {
        const key = ++uploads
        store.commit('attachment', { key, id: null, name: file.name, state: 'uploading', ready: false, failed: false, error: null })

        try {
            const { data: started } = await client().post(endpoint(), { fileName: file.name, size: file.size })
            if (!update(key, { id: started.id, name: started.name })) {
                return
            }

            // fetch, not the shared axios client: the upload URL is signed
            // for exactly the headers the host returned, and the client's
            // defaults (CSRF, embed token) would break the signature.
            const response = await fetch(started.upload.url, {
                method: started.upload.method || 'PUT',
                headers: started.upload.headers || {},
                body: file,
            })
            if (!response.ok) {
                throw new Error(`The upload was refused (${response.status}).`)
            }

            const { data: finished } = await client().post(`${endpoint()}/${started.id}/finish`)
            await pollUntilSettled(key, update(key, finished))
        } catch (error) {
            update(key, {
                ready: false,
                failed: true,
                error: error.response?.data?.message || error.message || 'The file could not be uploaded.',
            })
        }
    }

    const detach = () => store.commit('attachment', null)

    return { attach, detach }
}
