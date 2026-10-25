<template>
    <div ref="container" class="flex-grow overflow-y-auto">
        <slot />
    </div>
</template>

<script setup>
import { ref, onMounted, nextTick } from 'vue'
import { useStore } from 'vuex'

const store = useStore()
const container = ref(null)

// A conversation opens at its latest message. Anything else, such as the list
// of past conversations, opens at its top, not wherever the last page was left.
const scrollToStart = () => {
    const el = container.value
    if (el) {
        el.scrollTop = el.querySelector('[data-message-id]') ? el.scrollHeight : 0
    }
}

const scrollToNewMessage = () => {
    const el = container.value
    if (!el) return

    const messages = el.querySelectorAll('[data-message-id]')
    if (!messages.length) return

    const lastMessage = messages[messages.length - 1]
    const containerRect = el.getBoundingClientRect()
    const messageRect = lastMessage.getBoundingClientRect()

    // Scroll so the top of the new message is within 30px of the container top
    const offset = messageRect.top - containerRect.top + el.scrollTop - 30
    el.scrollTo({ top: offset, behavior: 'smooth' })
}

// Watch for new messages via MutationObserver on the container
onMounted(() => {
    const el = container.value
    if (!el) return

    const observer = new MutationObserver(() => {
        nextTick(scrollToNewMessage)
    })

    observer.observe(el, { childList: true, subtree: true })
})

store.watch(
    (state) => state.open,
    (isOpen) => {
        if (isOpen) {
            nextTick(scrollToStart)
        }
    }
)

store.watch(
    (state) => state.page,
    () => nextTick(scrollToStart)
)

defineExpose({ scrollToStart, scrollToNewMessage })
</script>
