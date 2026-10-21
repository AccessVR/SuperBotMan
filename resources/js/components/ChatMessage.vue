<template>
    <li
        ref="message"
        v-if="visible" 
        :data-message-id="props.message.id"
        :class="[
            'flex mb-2 :last:mb-0',
            {
                'max-w-[85%] ml-auto': props.message.from === 'visitor',
                'w-full': props.message.from !== 'visitor',    
            }
        ]"
    >
        <div
            v-if="props.message.from !== 'visitor'" 
            class="flex-shrink-0 mt-1.5 mr-2"
        >
            <div
                class="w-6 h-6 rounded-full flex items-center justify-center bg-sbm-main"
            >
                <img
                    v-if="avatar"
                    :src="avatar"
                    class="w-full h-full object-cover rounded-full"
                >
                <span
                    v-else
                    class="icon w-4 h-4"
                >
                    <span v-html="icon"></span>
                </span>
            </div>
        </div>
        <div
            v-if="loading || props.message.type === MessageTypes.TypingIndicator"
            class="py-2 text-sm"
        >
            <div class="flex items-center gap-2">
                <div class="my-1 w-3 h-3 flex-shrink-0 rounded-full bg-sbm-ink animate-pulse"></div>
                <span
                    v-if="loading && store.state.activity"
                    class="text-xs text-sbm-ink-muted animate-pulse"
                >{{ store.state.activity }}&hellip;</span>
            </div>
        </div>
        <div
            v-else-if="props.message.from === 'chatbot'"
            :class="[
                'message-text py-2 px-4 rounded-lg text-sm text-sbm-ink',
                {
                    'bg-sbm-surface-strong': props.message.from === 'visitor',
                    'bg-sbm-surface': props.message.from !== 'visitor',
                }
            ]"
            @click="onMessageClick"
            v-html="props.message.text"
        ></div>
        <div 
            v-else
            :class="[
                'message-text py-2 px-4 rounded-lg text-sm text-sbm-ink',
                {
                    'bg-sbm-surface-strong': props.message.from === 'visitor',
                    'bg-sbm-surface': props.message.from !== 'visitor',
                }
            ]"
        >
            <div
                v-if="props.message.attachment?.name"
                :class="['flex items-center gap-1 text-xs text-sbm-ink-muted', { 'mb-1': props.message.text }]"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                </svg>
                <span class="truncate">{{ props.message.attachment.name }}</span>
            </div>
            {{ props.message.text }}
        </div>
    </li>
</template>

<script setup>
import { ref, onMounted, computed } from 'vue'
import { useStore } from 'vuex'
import { MessageTypes, emitMessage } from '../utils'

const message = ref(null)

const emit = defineEmits(['message'])

const props = defineProps({
    message: {
        type: Object,
        required: true
    },
    loading: {
        type: Boolean,
        default: false,
    },
    pageId: {
        type: String,
        default: null,
    },
})

let visible = ref(props.message.type === MessageTypes.TypingIndicator)

const store = useStore()

const page = computed(() => {
    if (!props.pageId) return null
    return (store.state.config.pages || []).find(p => p.id === props.pageId) || null
})

const icon = computed(() => {
    if (props.message.additionalParameters?.icon) {
        return store.state.config.icons[props.message.additionalParameters.icon]
    } else if (props.message.from === 'visitor') {
        return store.state.config.icons.user
    } else {
        return page.value?.icon || store.state.config.icons.bot
    }
})

const pageAvatar = computed(() => page.value?.avatar || null)

const avatar = computed(() => {
    if (props.message.additionalParameters?.avatar) {
        return props.message.additionalParameters.avatar
    }
    if (props.message.from !== 'visitor') {
        return pageAvatar.value
    }
    return null
})

// Links the assistant writes to in-app pages (same origin as the host) are
// handed to the host as a `navigate` client action so it can route them
// client-side (Nova.visit) instead of a full-page load or new tab. Genuinely
// external links, modified clicks, and explicit new-tab links pass through.
const onMessageClick = (event) => {
    // On an external site "same origin as this iframe" means an APP
    // link, and the embedding page has no router to hand it to — let
    // every link behave as the server rendered it (app links get
    // target=_blank server-side in embed mode).
    if (window.superbotmanWidget?.embedded) {
        return
    }
    const anchor = event.target.closest('a')
    if (!anchor) {
        return
    }
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return
    }
    if (anchor.target === '_blank' || anchor.origin !== window.location.origin) {
        return
    }
    event.preventDefault()
    emitMessage('chat.clientAction', {
        action: 'navigate',
        payload: { url: anchor.pathname + anchor.search + anchor.hash },
    })
}

onMounted(() => {
    setTimeout(() => {
        visible.value = props.message.type !== MessageTypes.TypingIndicator
        emit('message', props.message, message.value?.$el)
    }, (props.message.timeout || 0) * 1000)
})
</script>