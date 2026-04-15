(function () {
    const fallbackBasePath = window.location.pathname.includes("/wp-content/")
        ? window.location.pathname.split("/wp-content/")[0]
        : "";
    const settings = typeof window.MyChatSettings !== "undefined"
        ? window.MyChatSettings
        : {
            apiBase: new URL(`${fallbackBasePath}/wp-json/chat/v1/`, window.location.origin).toString(),
            pollTimeout: 20,
            strings: {
                loginError: "نام کاربری یا رمز عبور نادرست است.",
                networkError: "ارتباط با سرور برقرار نشد.",
                emptyMessage: "متن یا فایل را انتخاب کنید.",
                sessionExpired: "نشست شما منقضی شد. دوباره وارد شوید.",
                sending: "در حال ارسال...",
                chatTitle: "چت مسنجر",
            },
        };
    const root = document.getElementById("mychat-app");

    if (!root) {
        return;
    }

    const storageKeys = {
        token: "mychat_token",
        userId: "mychat_user_id",
        username: "mychat_username",
    };

    const state = {
        token: localStorage.getItem(storageKeys.token) || "",
        userId: Number(localStorage.getItem(storageKeys.userId) || 0),
        username: localStorage.getItem(storageKeys.username) || "",
        lastId: 0,
        pollAbortController: null,
        isPolling: false,
    };

    const elements = {
        loginScreen: root.querySelector('[data-screen="login"]'),
        chatScreen: root.querySelector('[data-screen="chat"]'),
        loginForm: document.getElementById("mychat-login-form"),
        loginStatus: document.getElementById("mychat-login-status"),
        headerTitle: document.getElementById("mychat-header-title"),
        headerSubtitle: document.getElementById("mychat-header-subtitle"),
        avatarLetter: document.getElementById("mychat-avatar-letter"),
        logoutButton: document.getElementById("mychat-logout-btn"),
        messages: document.getElementById("mychat-messages"),
        composer: document.getElementById("mychat-composer"),
        messageInput: document.getElementById("mychat-message-input"),
        attachmentInput: document.getElementById("mychat-attachment"),
        filePreview: document.getElementById("mychat-file-preview"),
    };

    function setScreen(screen) {
        elements.loginScreen.classList.toggle("is-hidden", screen !== "login");
        elements.chatScreen.classList.toggle("is-hidden", screen !== "chat");
    }

    function setSession(session) {
        state.token = session.token;
        state.userId = Number(session.userId);
        state.username = session.username;

        localStorage.setItem(storageKeys.token, state.token);
        localStorage.setItem(storageKeys.userId, String(state.userId));
        localStorage.setItem(storageKeys.username, state.username);
    }

    function clearSession() {
        state.token = "";
        state.userId = 0;
        state.username = "";
        state.lastId = 0;
        stopPolling();
        localStorage.removeItem(storageKeys.token);
        localStorage.removeItem(storageKeys.userId);
        localStorage.removeItem(storageKeys.username);
        renderEmpty();
        resetComposer();
        elements.loginStatus.textContent = "";
        setScreen("login");
    }

    function getHeaders(extra) {
        const headers = extra ? { ...extra } : {};

        if (state.token) {
            headers["X-Chat-Token"] = state.token;
        }

        return headers;
    }

    async function request(endpoint, options) {
        const response = await fetch(`${settings.apiBase}${endpoint}`, options);
        const data = await response.json().catch(() => ({}));

        if (response.status === 401) {
            clearSession();
            throw new Error(settings.strings.sessionExpired);
        }

        if (!response.ok || data.status === "error") {
            throw new Error(data.message || settings.strings.networkError);
        }

        return data;
    }

    function escapeHtml(text) {
        const node = document.createElement("div");
        node.textContent = text || "";
        return node.innerHTML;
    }

    function formatTime(dateValue) {
        const date = new Date(String(dateValue).replace(" ", "T"));

        if (Number.isNaN(date.getTime())) {
            return "";
        }

        return new Intl.DateTimeFormat("fa-IR", {
            hour: "2-digit",
            minute: "2-digit",
        }).format(date);
    }

    function createMediaMarkup(message) {
        if (!message.file_url) {
            return "";
        }

        if (message.file_type === "image") {
            return `<div class="mychat-media"><img src="${message.file_url}" alt="image message" loading="lazy"></div>`;
        }

        if (message.file_type === "video") {
            return `<div class="mychat-media"><video controls preload="metadata"><source src="${message.file_url}"></video></div>`;
        }

        if (message.file_type === "audio") {
            return `<div class="mychat-media"><audio controls preload="metadata"><source src="${message.file_url}"></audio></div>`;
        }

        return `<a class="mychat-file-link" href="${message.file_url}" target="_blank" rel="noopener noreferrer">دانلود فایل</a>`;
    }

    function renderEmpty() {
        elements.messages.innerHTML = '<div class="mychat-empty">هنوز پیامی ثبت نشده است.</div>';
    }

    function scrollToBottom(force) {
        const distance = elements.messages.scrollHeight - elements.messages.scrollTop - elements.messages.clientHeight;

        if (force || distance < 160) {
            elements.messages.scrollTop = elements.messages.scrollHeight;
        }
    }

    function renderMessages(messages, replace) {
        if (!Array.isArray(messages)) {
            return;
        }

        if (replace) {
            elements.messages.innerHTML = "";
        } else if (elements.messages.querySelector(".mychat-empty")) {
            elements.messages.innerHTML = "";
        }

        if (replace && messages.length === 0) {
            renderEmpty();
            return;
        }

        const fragment = document.createDocumentFragment();

        messages.forEach((message) => {
            const item = document.createElement("article");
            const isMine = Number(message.user_id) === state.userId;
            item.className = `mychat-message ${isMine ? "is-sent" : "is-received"}`;
            item.dataset.id = String(message.id);

            item.innerHTML = `
                <div class="mychat-message-head">
                    <span class="mychat-author">${escapeHtml(isMine ? "شما" : message.username || `کاربر ${message.user_id}`)}</span>
                    <time class="mychat-time">${escapeHtml(formatTime(message.created_at))}</time>
                </div>
                ${createMediaMarkup(message)}
                ${message.message ? `<p class="mychat-text">${escapeHtml(message.message)}</p>` : ""}
            `;

            fragment.appendChild(item);
            state.lastId = Math.max(state.lastId, Number(message.id) || 0);
        });

        elements.messages.appendChild(fragment);
        scrollToBottom(replace || messages.length > 0);
    }

    async function loadInitialMessages() {
        const data = await request(`messages?user_id=${state.userId}`, {
            method: "GET",
            headers: getHeaders(),
        });

        state.lastId = 0;
        renderMessages(data.messages || [], true);
    }

    async function pollMessages() {
        if (!state.token || state.isPolling) {
            return;
        }

        state.isPolling = true;
        state.pollAbortController = new AbortController();

        try {
            const query = new URLSearchParams({
                user_id: String(state.userId),
                last_id: String(state.lastId),
                timeout: String(settings.pollTimeout || 20),
            });

            const data = await request(`messages?${query.toString()}`, {
                method: "GET",
                headers: getHeaders(),
                signal: state.pollAbortController.signal,
            });

            renderMessages(data.messages || [], false);
        } catch (error) {
            if (error.name !== "AbortError" && state.token) {
                elements.headerSubtitle.textContent = error.message;
                setTimeout(() => {
                    if (state.token) {
                        elements.headerSubtitle.textContent = "اتصال برقرار است";
                    }
                }, 2500);
            }
        } finally {
            state.isPolling = false;
            state.pollAbortController = null;

            if (state.token) {
                window.setTimeout(pollMessages, 250);
            }
        }
    }

    function stopPolling() {
        if (state.pollAbortController) {
            state.pollAbortController.abort();
        }

        state.pollAbortController = null;
        state.isPolling = false;
    }

    function resizeComposer() {
        elements.messageInput.style.height = "auto";
        elements.messageInput.style.height = `${Math.min(elements.messageInput.scrollHeight, 140)}px`;
    }

    function resetComposer() {
        elements.composer.reset();
        elements.filePreview.classList.add("is-hidden");
        elements.filePreview.innerHTML = "";
        elements.messageInput.style.height = "52px";
    }

    function renderAttachmentPreview(file) {
        if (!file) {
            elements.filePreview.classList.add("is-hidden");
            elements.filePreview.innerHTML = "";
            return;
        }

        const isImage = file.type.startsWith("image/");
        const imageMarkup = isImage ? `<img src="${URL.createObjectURL(file)}" alt="preview">` : "";

        elements.filePreview.innerHTML = `
            ${imageMarkup}
            <div class="mychat-file-meta">
                <strong class="mychat-file-name">${escapeHtml(file.name)}</strong>
                <span>${escapeHtml(file.type || "file")}</span>
            </div>
            <button type="button" class="mychat-icon-btn mychat-file-remove" aria-label="حذف فایل">×</button>
        `;
        elements.filePreview.classList.remove("is-hidden");
        elements.filePreview.querySelector("button").addEventListener("click", () => {
            elements.attachmentInput.value = "";
            renderAttachmentPreview(null);
        }, { once: true });
    }

    async function bootstrapChat() {
        elements.headerTitle.textContent = state.username || settings.strings.chatTitle;
        elements.headerSubtitle.textContent = "اتصال برقرار است";
        elements.avatarLetter.textContent = (state.username || "M").charAt(0).toUpperCase();
        setScreen("chat");
        await loadInitialMessages();
        pollMessages();
    }

    elements.loginForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        const submitButton = elements.loginForm.querySelector("button[type='submit']");
        const formData = new FormData(elements.loginForm);
        const payload = {
            username: String(formData.get("username") || "").trim(),
            password: String(formData.get("password") || "").trim(),
        };

        elements.loginStatus.textContent = "";
        submitButton.disabled = true;

        try {
            const data = await request("login", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify(payload),
            });

            setSession({ token: data.token, userId: data.user_id, username: data.username });
            elements.loginForm.reset();
            await bootstrapChat();
        } catch (error) {
            elements.loginStatus.textContent = error.message || settings.strings.loginError;
        } finally {
            submitButton.disabled = false;
        }
    });

    elements.logoutButton.addEventListener("click", async () => {
        try {
            await request("logout", {
                method: "POST",
                headers: { ...getHeaders({ "Content-Type": "application/json" }) },
                body: JSON.stringify({ user_id: state.userId }),
            });
        } catch (error) {
            // Ignore logout transport errors and clear local state anyway.
        }

        clearSession();
    });

    elements.composer.addEventListener("submit", async (event) => {
        event.preventDefault();

        const submitButton = elements.composer.querySelector("button[type='submit']");
        const message = elements.messageInput.value.trim();
        const attachment = elements.attachmentInput.files[0];

        if (!message && !attachment) {
            elements.headerSubtitle.textContent = settings.strings.emptyMessage;
            return;
        }

        const payload = new FormData();
        payload.append("user_id", String(state.userId));
        payload.append("message", message);

        if (attachment) {
            payload.append("attachment", attachment);
        }

        submitButton.disabled = true;
        elements.headerSubtitle.textContent = settings.strings.sending;

        try {
            await request("send", {
                method: "POST",
                headers: getHeaders(),
                body: payload,
            });

            resetComposer();
            await loadInitialMessages();
            elements.headerSubtitle.textContent = "اتصال برقرار است";
        } catch (error) {
            elements.headerSubtitle.textContent = error.message;
        } finally {
            submitButton.disabled = false;
        }
    });

    elements.messageInput.addEventListener("input", resizeComposer);
    elements.attachmentInput.addEventListener("change", (event) => {
        renderAttachmentPreview(event.target.files[0] || null);
    });

    resizeComposer();

    if (state.token && state.userId) {
        bootstrapChat().catch(() => {
            clearSession();
        });
    } else {
        renderEmpty();
        setScreen("login");
    }
})();