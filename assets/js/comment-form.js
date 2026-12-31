/**
 * Stop Comment Spam: gets the comment form's token once somebody starts to use the form, and holds a submit back
 * until the token is there and old enough. The server does the checking; this only makes sure that a person's comment
 * passes it.
 */
(() => {
  'use strict'

  const SELECTOR = 'input[data-wscs-endpoint]'
  const EVENTS = ['focusin', 'input', 'pointerdown', 'touchstart']
  const SECOND = 1000

  /** Ask for a new token this long before the old one expires. */
  const MARGIN = 60 * SECOND

  /**
   * @param {HTMLInputElement} field The token's hidden field.
   */
  const setup = (field) => {
    const form = field.form
    if (!form) {
      return
    }

    let pending = null
    let readyAt = 0
    let expiresAt = 0
    let submitting = false

    const reset = () => {
      field.value = ''
      pending = null
      readyAt = 0
      expiresAt = 0
      submitting = false
    }

    const isUsable = () => field.value !== '' && Date.now() < expiresAt - MARGIN

    /**
     * Get a token, once. Without one (offline, or the REST API is blocked) the form is sent anyway, and the server
     * says what's wrong.
     * @returns {Promise<void>}
     */
    const request = () => {
      pending ??= fetch(field.dataset.wscsEndpoint, {
        method: 'POST',
        credentials: 'omit',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ post: Number(field.dataset.wscsPost) }),
      })
        .then((response) => response.ok ? response.json() : Promise.reject(new Error(String(response.status))))
        .then((data) => {
          const now = Date.now()
          field.value = String(data.token)
          readyAt = now + Number(data.wait) * SECOND
          expiresAt = now + Number(data.expires) * SECOND
        })
        .catch(() => {
          reset()
        })

      return pending
    }

    const wait = () => new Promise((resolve) => {
      setTimeout(resolve, Math.max(0, readyAt - Date.now()))
    })

    EVENTS.forEach((type) => {
      form.addEventListener(type, () => {
        if (!isUsable()) {
          request()
        }
      }, { passive: true })
    })

    form.addEventListener('submit', (event) => {
      if (submitting || (isUsable() && Date.now() >= readyAt)) {
        return
      }

      event.preventDefault()
      const submitter = event.submitter
      if (!isUsable()) {
        reset()
      }

      request().then(wait).then(() => {
        submitting = true
        setTimeout(() => {
          submitting = false
        })
        // Not form.submit(): the form's button is named "submit", which hides that method.
        if (submitter) {
          form.requestSubmit(submitter)
        } else {
          form.requestSubmit()
        }
      })
    })

    // A page that comes back with the back button gets a new token: the old one was used.
    window.addEventListener('pageshow', (event) => {
      if (event.persisted) {
        reset()
      }
    })
    reset()
  }

  document.querySelectorAll(SELECTOR).forEach(setup)
})()
