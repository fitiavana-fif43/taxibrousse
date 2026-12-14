(function () {
    var forms = document.querySelectorAll('form[data-network-resilient]');

    forms.forEach(function (form) {
        var status = form.querySelector('[data-network-status]');
        var error = form.querySelector('[data-network-error]');
        var retryButton = form.querySelector('[data-network-retry]');
        var submitButton = form.querySelector('button[type="submit"]');
        var attempted = false;
        var submitting = false;

        function setStatus(message, state) {
            status.textContent = message;
            status.dataset.connection = state;
        }

        function showError(message, canRetry) {
            error.textContent = message;
            error.hidden = false;
            retryButton.hidden = !canRetry;
        }

        function updateConnection() {
            if (navigator.onLine) {
                setStatus(form.dataset.messageOnline, 'online');
                if (attempted && !submitting) {
                    showError(form.dataset.messageRetryReady, true);
                }
                return;
            }

            setStatus(form.dataset.messageOffline, 'offline');
            if (attempted) {
                showError(form.dataset.messageOffline, true);
            }
        }

        async function sendForm() {
            if (submitting) {
                return;
            }

            attempted = true;
            if (!navigator.onLine) {
                updateConnection();
                return;
            }

            submitting = true;
            error.hidden = true;
            retryButton.hidden = true;
            submitButton.disabled = true;
            retryButton.disabled = true;
            setStatus(form.dataset.messageSending, 'sending');

            try {
                var body = new URLSearchParams();
                new FormData(form).forEach(function (value, key) {
                    body.append(key, value.toString());
                });

                var response = await fetch(form.action, {
                    method: form.method.toUpperCase(),
                    credentials: 'same-origin',
                    headers: { Accept: 'text/html' },
                    body: body
                });

                if (response.redirected) {
                    var destination = new URL(response.url, window.location.href);
                    if (destination.origin === window.location.origin) {
                        window.location.assign(destination.href);
                        return;
                    }

                    showError(form.dataset.messageServerError, true);
                    return;
                }

                if (!response.ok) {
                    showError(form.dataset.messageServerError, true);
                    return;
                }

                var html = await response.text();
                var documentResponse = new DOMParser().parseFromString(html, 'text/html');
                var serverError = documentResponse.querySelector('[role="alert"]');
                if (serverError && serverError.textContent.trim() !== '') {
                    showError(serverError.textContent.trim(), false);
                    return;
                }

                showError(form.dataset.messageServerError, true);
            } catch (requestError) {
                showError(
                    navigator.onLine
                        ? form.dataset.messageConnectionError
                        : form.dataset.messageOffline,
                    true
                );
            } finally {
                submitting = false;
                submitButton.disabled = false;
                retryButton.disabled = false;
                setStatus(
                    navigator.onLine ? form.dataset.messageOnline : form.dataset.messageOffline,
                    navigator.onLine ? 'online' : 'offline'
                );
            }
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            sendForm();
        });
        retryButton.addEventListener('click', sendForm);
        window.addEventListener('online', updateConnection);
        window.addEventListener('offline', updateConnection);

        updateConnection();
    });
})();
