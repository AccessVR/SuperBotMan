<template>
    <div class="relative bg-sbm-surface rounded-3xl shadow-sm">
        <!-- Padding, not margin: the strip's top margin would collapse through
             the composer and land above it instead of inside. -->
        <div v-if="attachment" class="px-3 pt-3">
            <div
                class="flex items-center gap-2 px-3 py-2 rounded-2xl bg-sbm-surface-strong text-xs text-sbm-ink"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 flex-shrink-0 text-sbm-ink-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                </svg>
                <span class="flex-1 min-w-0 truncate" :title="attachment.name">{{ attachment.name }}</span>
                <span
                    :class="['flex-shrink-0', attachment.failed ? 'text-red-500' : 'text-sbm-ink-muted']"
                    :title="attachment.error || ''"
                >{{ attachmentStatus }}</span>
                <button
                    type="button"
                    class="flex-shrink-0 text-sbm-ink-muted hover:text-sbm-ink"
                    title="Remove attachment"
                    @click="detach"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                    <span class="sr-only">Remove attachment</span>
                </button>
            </div>
        </div>
        <template v-if="attachmentsEnabled">
            <button
                type="button"
                class="absolute left-2 bottom-2 w-7 h-7 rounded-full text-sbm-ink-muted hover:text-sbm-ink flex items-center justify-center disabled:opacity-40 disabled:cursor-not-allowed"
                :disabled="$store.state.loading || $store.state.waiting"
                title="Attach a file"
                @click="chooseFile"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                </svg>
                <span class="sr-only">Attach a file</span>
            </button>
            <input
                ref="fileInput"
                type="file"
                class="hidden"
                @change="onFileChosen"
            >
        </template>
        <textarea
            ref="textarea"
            rows="1"
            :class="[
                'block w-full pr-12 py-3 bg-transparent text-sbm-ink border-none outline-none focus:outline-none focus:ring-0 active:outline-none resize-none sbm-form-field leading-5 max-h-32 overflow-y-auto rounded-3xl placeholder:text-sbm-ink-muted',
                attachmentsEnabled ? 'pl-11' : 'pl-4',
            ]"
            @input="onInput"
            @keydown="onKeyDown"
            @paste="onPaste"
            :placeholder="$store.state.config.placeholderText"
            v-model="$store.state.input.text"
        ></textarea>
        <button
            type="button"
            class="absolute right-2 bottom-2 w-7 h-7 rounded-full bg-sbm-main text-sbm-on-main flex items-center justify-center transition-opacity disabled:opacity-40 disabled:cursor-not-allowed"
            :disabled="!canSend"
            @click="onSubmit"
            :title="attachmentHoldsSend ? 'Waiting for the attachment to be ready' : 'Send (Ctrl/⌘+Enter)'"
        >
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-7 7m7-7l7 7" />
            </svg>
            <span class="sr-only">Send</span>
        </button>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, watch, nextTick } from 'vue'
import { useStore } from 'vuex'
import { attachmentsConfig, useAttachmentUpload } from '../composables/useAttachmentUpload'
import { pastedFile } from '../utils'

const store = useStore()
const emit = defineEmits(['submit'])

const textarea = ref(null)
const fileInput = ref(null)

const { attach, detach } = useAttachmentUpload(store)

const attachmentsEnabled = computed(() => !!attachmentsConfig(store)?.endpoint)
const attachment = computed(() => store.state.input.attachment)

// An attachment holds Send until the host says it is ready, so the agent
// never receives a file it cannot use yet.
const attachmentHoldsSend = computed(() => !!attachment.value && !attachment.value.ready)

const attachmentStatus = computed(() => {
    if (attachment.value?.failed) {
        return 'Couldn’t upload'
    }
    if (attachment.value?.ready) {
        return 'Ready'
    }
    return attachment.value?.state === 'uploading' ? 'Uploading…' : 'Processing…'
})

const chooseFile = () => fileInput.value?.click()

const onFileChosen = (event) => {
    const [file] = event.target.files || []
    // Cleared so choosing the same file again still fires change.
    event.target.value = ''
    if (file) {
        attach(file)
    }
}

// A pasted screenshot or copied file attaches, as if it had been picked with
// the paperclip. Pasted text still goes into the field as usual.
const onPaste = (event) => {
    if (!attachmentsEnabled.value) {
        return
    }

    const file = pastedFile(event.clipboardData)

    if (file) {
        event.preventDefault()
        attach(file)
    }
}

const resize = () => {
    const el = textarea.value
    if (!el) return
    if (!el.value) {
        // Empty — let rows="1" provide the natural one-line height.
        // The widget's chat iframe is display:none until the parent
        // page calls open(), so scrollHeight read at mount time comes
        // back wrong; writing that as an inline height collapses or
        // inflates the field until the first keystroke re-runs resize.
        el.style.height = ''
        return
    }
    el.style.height = 'auto'
    el.style.height = Math.min(el.scrollHeight, 128) + 'px'
}

const focus = () => {
    nextTick(() => {
        textarea.value?.focus()
        // If the input was preloaded programmatically, the height
        // hasn't been recalculated yet — do it now so wrapped text
        // isn't clipped at the single-line default.
        resize()
    })
}

onMounted(focus)

// External writes to input.text (e.g. startConversation preload)
// don't trigger onInput, so recompute height when text changes from
// outside this component too.
watch(
    () => store.state.input.text,
    () => nextTick(resize)
)

defineExpose({ focus })

const canSend = computed(() =>
    (!!store.state.input.text?.trim() || !!attachment.value?.ready)
        && !attachmentHoldsSend.value
        && !store.state.loading
        && !store.state.waiting
)

const onInput = () => resize()

const onKeyDown = (event) => {
    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
        event.preventDefault()
        onSubmit()
    }
}

const onSubmit = () => {
    if (canSend.value) {
        emit('submit')
    }
}
</script>
