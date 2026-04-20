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
                changePasswordSuccess: "رمز عبور با موفقیت تغییر کرد.",
                changePasswordLoggedOut: "رمز عبور تغییر کرد و از همه دستگاه‌ها خارج شدید. دوباره وارد شوید.",
                changePasswordConfirm: "با تغییر رمز از همه دستگاه‌ها خارج می‌شوید. ادامه می‌دهید؟",
                changePasswordMismatch: "تکرار رمز عبور با رمز جدید یکسان نیست.",
                changePasswordTooShort: "رمز عبور جدید باید حداقل 6 کاراکتر باشد.",
                chatTitle: "بوگو",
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
        themePreference: "mychat_theme_preference",
        rememberedUsername: "mychat_remembered_username",
        rememberedPassword: "mychat_remembered_password",
        rememberCredentials: "mychat_remember_credentials",
    };

    const colorPalette = [
        "#8e44ec",
        "#d2691e",
        "#00897b",
        "#c62828",
        "#1565c0",
        "#6a1b9a",
        "#2e7d32",
        "#ef6c00",
    ];

    const chatAdminUsernames = ["ebrahim", "nazanin"];
    const appTimeZone = "Asia/Tehran";

    function createAdminState() {
        return {
            users: [],
            userPage: 1,
            userTotalPages: 1,
            userTotal: 0,
            search: "",
            logs: [],
            logPage: 1,
            logTotalPages: 1,
            logTotal: 0,
        };
    }

    function canUseEnterToSend() {
        const userAgent = navigator.userAgent || "";
        const hasMobileUserAgent = /Android|iPhone|iPad|iPod|Mobile|Windows Phone/i.test(userAgent);
        const hasCoarsePointer = window.matchMedia("(pointer: coarse)").matches;
        const hasFinePointer = window.matchMedia("(pointer: fine)").matches;
        const canHover = window.matchMedia("(hover: hover)").matches;
        const touchPoints = navigator.maxTouchPoints || 0;

        return !hasMobileUserAgent && hasFinePointer && canHover && !hasCoarsePointer && touchPoints === 0 && window.matchMedia("(min-width: 1024px)").matches;
    }

    function isTouchLikeInterface() {
        return window.matchMedia("(hover: none), (pointer: coarse)").matches;
    }

    function isMobileViewport() {
        return window.matchMedia("(max-width: 919px)").matches;
    }

    const state = {
        token: localStorage.getItem(storageKeys.token) || "",
        userId: Number(localStorage.getItem(storageKeys.userId) || 0),
        username: localStorage.getItem(storageKeys.username) || "",
        themePreference: localStorage.getItem(storageKeys.themePreference) || "dark",
        replyTarget: null,
        editTarget: null,
        lastId: 0,
        oldestId: 0,
        hasOlderMessages: false,
        isLoadingOlderMessages: false,
        rooms: [],
        users: [],
        activeConversation: {
            type: "global",
            recipientId: 0,
            title: "دورهمی",
            subtitle: "چت عمومی",
        },
        isRefreshingContacts: false,
        pollAbortController: null,
        isPolling: false,
        swipeGesture: null,
        uploadProgress: 0,
        seenMarker: "",
        messageReceipts: {},
        messageActionTargetId: 0,
        hasOpenedConversation: false,
        roomSearchQuery: "",
        conversationSnapshots: {},
        admin: createAdminState(),
    };

    const elements = {
        shell: document.getElementById("mychat-shell"),
        loginScreen: root.querySelector('[data-screen="login"]'),
        chatScreen: root.querySelector('[data-screen="chat"]'),
        loginForm: document.getElementById("mychat-login-form"),
        loginStatus: document.getElementById("mychat-login-status"),
        rememberCredentials: document.getElementById("mychat-remember-credentials"),
        headerTitle: document.getElementById("mychat-header-title"),
        headerSubtitle: document.getElementById("mychat-header-subtitle"),
        avatarLetter: document.getElementById("mychat-avatar-letter"),
        themeToggle: document.getElementById("mychat-theme-toggle"),
        accountButton: document.getElementById("mychat-account-btn"),
        logoutButton: document.getElementById("mychat-logout-btn"),
        sidebar: document.getElementById("mychat-sidebar"),
        sidebarMenu: root.querySelector(".mychat-sidebar-menu"),
        sidebarToggle: document.getElementById("mychat-sidebar-toggle"),
        sidebarClose: document.getElementById("mychat-sidebar-close"),
        sidebarOverlay: document.getElementById("mychat-sidebar-overlay"),
        roomSearch: document.getElementById("mychat-room-search"),
        roomList: document.getElementById("mychat-room-list"),
        pinnedBar: document.getElementById("mychat-pinned-bar"),
        pinnedLabel: document.getElementById("mychat-pinned-label"),
        pinnedText: document.getElementById("mychat-pinned-text"),
        messages: document.getElementById("mychat-messages"),
        composer: document.getElementById("mychat-composer"),
        messageInput: document.getElementById("mychat-message-input"),
        attachmentInput: document.getElementById("mychat-attachment"),
        fileButton: root.querySelector('.mychat-file-btn'),
        replyPreview: document.getElementById("mychat-reply-preview"),
        editPreview: document.getElementById("mychat-edit-preview"),
        filePreview: document.getElementById("mychat-file-preview"),
        historyLoader: document.getElementById("mychat-history-loader"),
        mediaViewer: document.getElementById("mychat-media-viewer"),
        mediaViewerBody: document.getElementById("mychat-media-viewer-body"),
        mediaViewerTitle: document.getElementById("mychat-media-viewer-title"),
        mediaDownload: document.getElementById("mychat-media-download"),
        receiptViewer: document.getElementById("mychat-receipt-viewer"),
        receiptViewerTitle: document.getElementById("mychat-receipt-viewer-title"),
        receiptViewerBody: document.getElementById("mychat-receipt-viewer-body"),
        messageActionsViewer: document.getElementById("mychat-message-actions-viewer"),
        messageActionsTitle: document.getElementById("mychat-message-actions-title"),
        messageActionsSubtitle: document.getElementById("mychat-message-actions-subtitle"),
        messageActionsList: document.getElementById("mychat-message-actions-list"),
        accountViewer: document.getElementById("mychat-account-viewer"),
        accountUsername: document.getElementById("mychat-account-username"),
        passwordForm: document.getElementById("mychat-password-form"),
        passwordStatus: document.getElementById("mychat-password-status"),
        passwordToggles: Array.from(document.querySelectorAll("[data-password-toggle]")),
        adminPanel: document.getElementById("mychat-admin-panel"),
        adminCreateForm: document.getElementById("mychat-admin-create-form"),
        adminCreateStatus: document.getElementById("mychat-admin-create-status"),
        adminCreatePasswordOutput: document.getElementById("mychat-admin-create-password-output"),
        adminCreatePasswordValue: document.getElementById("mychat-admin-create-password-value"),
        adminGenerateCreatePassword: document.getElementById("mychat-admin-generate-create-password"),
        adminCopyCreatePassword: document.getElementById("mychat-admin-copy-create-password"),
        adminSearchForm: document.getElementById("mychat-admin-search-form"),
        adminSearchInput: document.getElementById("mychat-admin-search-input"),
        adminClearSearch: document.getElementById("mychat-admin-clear-search"),
        adminUsersStatus: document.getElementById("mychat-admin-users-status"),
        adminUserList: document.getElementById("mychat-admin-user-list"),
        adminUsersPagination: document.getElementById("mychat-admin-users-pagination"),
        adminLogsStatus: document.getElementById("mychat-admin-logs-status"),
        adminLogList: document.getElementById("mychat-admin-log-list"),
        adminLogsPagination: document.getElementById("mychat-admin-logs-pagination"),
    };

    function setScreen(screen) {
        elements.loginScreen.classList.toggle("is-hidden", screen !== "login");
        elements.chatScreen.classList.toggle("is-hidden", screen !== "chat");
    }

    function setSession(session) {
        state.token = session.token;
        state.userId = Number(session.userId);
        state.username = session.username;
        state.themePreference = session.themePreference || state.themePreference || "light";
        state.admin = createAdminState();

        localStorage.setItem(storageKeys.token, state.token);
        localStorage.setItem(storageKeys.userId, String(state.userId));
        localStorage.setItem(storageKeys.username, state.username);
        localStorage.setItem(storageKeys.themePreference, state.themePreference);
    }

    function applyTheme(themePreference) {
        state.themePreference = themePreference === "dark" ? "dark" : "light";
        root.dataset.theme = state.themePreference;
        localStorage.setItem(storageKeys.themePreference, state.themePreference);

        if (elements.themeToggle) {
            elements.themeToggle.setAttribute("aria-label", state.themePreference === "dark" ? "فعال‌سازی تم روشن" : "فعال‌سازی تم تیره");
            elements.themeToggle.title = state.themePreference === "dark" ? "تم روشن" : "تم تیره";
        }
    }

    async function persistThemePreference(themePreference) {
        if (!state.token || !state.userId) {
            return;
        }

        await request("preferences", {
            method: "POST",
            headers: { ...getHeaders({ "Content-Type": "application/json" }) },
            body: JSON.stringify({
                user_id: state.userId,
                theme_preference: themePreference,
            }),
        });
    }

    function syncRememberedCredentials() {
        if (!elements.rememberCredentials) {
            return;
        }

        if (elements.rememberCredentials.checked) {
            localStorage.setItem(storageKeys.rememberCredentials, "1");
            localStorage.setItem(storageKeys.rememberedUsername, elements.loginForm.elements.username.value);
            localStorage.setItem(storageKeys.rememberedPassword, elements.loginForm.elements.password.value);
        } else {
            localStorage.removeItem(storageKeys.rememberCredentials);
            localStorage.removeItem(storageKeys.rememberedUsername);
            localStorage.removeItem(storageKeys.rememberedPassword);
        }
    }

    function restoreRememberedCredentials() {
        if (!elements.rememberCredentials) {
            return;
        }

        const shouldRemember = localStorage.getItem(storageKeys.rememberCredentials) === "1";
        elements.rememberCredentials.checked = shouldRemember;

        if (!shouldRemember) {
            return;
        }

        elements.loginForm.elements.username.value = localStorage.getItem(storageKeys.rememberedUsername) || "";
        elements.loginForm.elements.password.value = localStorage.getItem(storageKeys.rememberedPassword) || "";
    }

    function closeSidebar() {
        elements.sidebar.classList.remove("is-open");
        elements.sidebarOverlay.classList.remove("is-visible");
    }

    function enterOverviewMode() {
        state.hasOpenedConversation = false;

        if (elements.shell) {
            elements.shell.classList.add("is-overview");
        }

        openSidebar();
    }

    function leaveOverviewMode() {
        state.hasOpenedConversation = true;

        if (elements.shell) {
            elements.shell.classList.remove("is-overview");
        }
    }

    function resetPasswordForm() {
        if (!elements.passwordForm) {
            return;
        }

        elements.passwordForm.reset();
        if (elements.passwordStatus) {
            elements.passwordStatus.textContent = "";
        }
    }

    function closeAccountViewer() {
        if (!elements.accountViewer) {
            return;
        }

        elements.accountViewer.classList.add("is-hidden");
        elements.accountViewer.setAttribute("aria-hidden", "true");
        resetPasswordForm();
        setStatusMessage(elements.adminCreateStatus, "");
        setStatusMessage(elements.adminUsersStatus, "");
        setStatusMessage(elements.adminLogsStatus, "");
        elements.passwordToggles.forEach((button) => {
            const input = button.parentElement?.querySelector("input");

            if (input) {
                input.type = "password";
            }

            updatePasswordToggleButton(button, input);
        });
    }

    function openAccountViewer() {
        if (!elements.accountViewer) {
            return;
        }

        if (elements.accountUsername) {
            elements.accountUsername.textContent = state.username || "کاربر";
        }

        resetPasswordForm();
        renderAdminPanelVisibility();
        elements.accountViewer.classList.remove("is-hidden");
        elements.accountViewer.setAttribute("aria-hidden", "false");

        if (isCurrentUserChatAdmin()) {
            refreshAdminData(1, 1).catch((error) => {
                setStatusMessage(elements.adminUsersStatus, error.message || settings.strings.networkError);
            });
        }

        const firstInput = elements.passwordForm?.querySelector('input[name="current_password"]');
        if (firstInput) {
            firstInput.focus();
        }
    }

    function openSidebar() {
        elements.sidebar.classList.add("is-open");
        elements.sidebarOverlay.classList.add("is-visible");
    }

    function updatePasswordToggleButton(button, input) {
        if (!button || !input) {
            return;
        }

        const isVisible = input.type === "text";
        button.classList.toggle("is-active", isVisible);
        button.setAttribute("aria-label", isVisible ? "مخفی‌کردن رمز عبور" : "نمایش رمز عبور");
        button.textContent = isVisible ? "🙈" : "👁";
    }

    function setLoginStatus(message) {
        if (elements.loginStatus) {
            elements.loginStatus.textContent = message || "";
        }
    }

    function forceRelogin(message) {
        clearSession();
        setLoginStatus(message);
        restoreRememberedCredentials();
    }

    function stopPolling() {
        if (state.pollAbortController) {
            state.pollAbortController.abort();
        }

        state.pollAbortController = null;
        state.isPolling = false;
    }

    function clearSession() {
        state.token = "";
        state.userId = 0;
        state.username = "";
        state.hasOpenedConversation = false;
        state.seenMarker = "";
        state.messageReceipts = {};
        state.admin = createAdminState();
        state.lastId = 0;
        state.rooms = [];
        state.users = [];
        state.activeConversation = {
            type: "global",
            recipientId: 0,
            title: "دورهمی",
            subtitle: "چت عمومی",
        };
        stopPolling();
        localStorage.removeItem(storageKeys.token);
        localStorage.removeItem(storageKeys.userId);
        localStorage.removeItem(storageKeys.username);
        localStorage.removeItem(storageKeys.themePreference);
        renderContacts();
        renderEmpty();
        resetComposer();
        resetAdminPanelState();
        closeMessageActionViewer();
        closeReceiptViewer();
        closeAccountViewer();
        closeSidebar();
        if (elements.shell) {
            elements.shell.classList.remove("is-overview");
        }
        elements.loginStatus.textContent = "";
        applyTheme("dark");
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

    function isCurrentUserChatAdmin() {
        return chatAdminUsernames.includes(String(state.username || "").trim().toLowerCase());
    }

    function setStatusMessage(node, message, tone) {
        if (!node) {
            return;
        }

        node.textContent = message || "";
        if (tone) {
            node.dataset.tone = tone;
        } else {
            delete node.dataset.tone;
        }
    }

    function setCreatePasswordOutput(password) {
        if (!elements.adminCreatePasswordOutput || !elements.adminCreatePasswordValue) {
            return;
        }

        elements.adminCreatePasswordValue.textContent = password || "";
        elements.adminCreatePasswordOutput.classList.toggle("is-hidden", !password);
    }

    function resetAdminPanelState() {
        state.admin = createAdminState();
        setCreatePasswordOutput("");
        setStatusMessage(elements.adminCreateStatus, "");
        setStatusMessage(elements.adminUsersStatus, "");
        setStatusMessage(elements.adminLogsStatus, "");

        if (elements.adminSearchInput) {
            elements.adminSearchInput.value = "";
        }

        if (elements.adminUserList) {
            elements.adminUserList.innerHTML = "";
        }

        if (elements.adminUsersPagination) {
            elements.adminUsersPagination.innerHTML = "";
        }

        if (elements.adminLogList) {
            elements.adminLogList.innerHTML = "";
        }

        if (elements.adminLogsPagination) {
            elements.adminLogsPagination.innerHTML = "";
        }
    }

    function generateSecurePassword(length = 12) {
        const characters = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%";
        const buffer = new Uint32Array(length);
        const cryptoObject = window.crypto || window.msCrypto;
        let password = "";

        if (cryptoObject?.getRandomValues) {
            cryptoObject.getRandomValues(buffer);
            for (let index = 0; index < buffer.length; index += 1) {
                password += characters[buffer[index] % characters.length];
            }
            return password;
        }

        for (let index = 0; index < length; index += 1) {
            password += characters[Math.floor(Math.random() * characters.length)];
        }

        return password;
    }

    async function copyTextToClipboard(text) {
        if (!text) {
            return false;
        }

        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
            return true;
        }

        const input = document.createElement("textarea");
        input.value = text;
        input.setAttribute("readonly", "readonly");
        input.style.position = "absolute";
        input.style.left = "-9999px";
        document.body.appendChild(input);
        input.select();
        const copied = document.execCommand("copy");
        input.remove();
        return copied;
    }

    function renderAdminPagination(container, page, totalPages, totalCount, pageAttribute) {
        if (!container) {
            return;
        }

        if (!totalCount) {
            container.innerHTML = "";
            return;
        }

        container.innerHTML = `
            <button type="button" class="mychat-secondary-btn" ${page <= 1 ? "disabled" : ""} ${page > 1 ? `${pageAttribute}="${page - 1}"` : ""}>قبلی</button>
            <span class="mychat-admin-pagination-copy">صفحه ${page} از ${Math.max(totalPages, 1)}<small>${totalCount} کاربر/رکورد</small></span>
            <button type="button" class="mychat-secondary-btn" ${page >= totalPages ? "disabled" : ""} ${page < totalPages ? `${pageAttribute}="${page + 1}"` : ""}>بعدی</button>
        `;
    }

    function getAdminActionLabel(action) {
        const labels = {
            create_user: "ساخت کاربر",
            update_username: "ویرایش نام کاربری",
            reset_password: "ریست رمز عبور",
            delete_user: "حذف کاربر",
        };

        return labels[action] || action;
    }

    function getAdminLogSummary(log) {
        const target = log.target_username || "-";
        const details = log.details || {};

        if (log.action === "create_user") {
            return `کاربر ${target} ساخته شد.`;
        }

        if (log.action === "update_username") {
            return `نام کاربری ${details.old_username || target} به ${details.new_username || target} تغییر کرد.`;
        }

        if (log.action === "reset_password") {
            return `رمز عبور ${target} ریست شد.`;
        }

        if (log.action === "delete_user") {
            return `کاربر ${target} حذف شد.`;
        }

        return `اقدام ${getAdminActionLabel(log.action)} روی ${target} ثبت شد.`;
    }

    function renderAdminUsers() {
        if (!elements.adminUserList || !elements.adminUsersPagination) {
            return;
        }

        if (!isCurrentUserChatAdmin()) {
            elements.adminUserList.innerHTML = "";
            elements.adminUsersPagination.innerHTML = "";
            return;
        }

        if (!state.admin.users.length) {
            elements.adminUserList.innerHTML = '<div class="mychat-admin-empty">کاربری برای نمایش پیدا نشد.</div>';
            renderAdminPagination(elements.adminUsersPagination, 1, 1, 0, "data-admin-users-page");
            return;
        }

        elements.adminUserList.innerHTML = state.admin.users.map((user) => `
            <article class="mychat-admin-user-card">
                <div class="mychat-admin-user-head">
                    <div class="mychat-admin-user-copy">
                        <strong>${escapeHtml(user.username)}</strong>
                        <span>ساخته‌شده در ${formatExactTime(user.created_at)}</span>
                    </div>
                    ${user.is_protected_admin ? '<span class="mychat-admin-chip">کاربر محافظت‌شده</span>' : ''}
                </div>

                <form class="mychat-form mychat-admin-inline-form" data-admin-update-form data-user-id="${user.id}">
                    <label class="mychat-field">
                        <span>ویرایش نام کاربری</span>
                        <input type="text" name="username" value="${escapeHtml(user.username)}" ${user.is_protected_admin ? "disabled" : ""}>
                    </label>
                    <div class="mychat-admin-inline-actions">
                        <button type="submit" class="mychat-secondary-btn" ${user.is_protected_admin ? "disabled" : ""}>ذخیره نام</button>
                    </div>
                </form>

                <form class="mychat-form mychat-admin-inline-form" data-admin-reset-form data-user-id="${user.id}" data-username="${escapeHtml(user.username)}">
                    <label class="mychat-field">
                        <span>رمز جدید</span>
                        <input type="text" name="password" autocomplete="off" placeholder="اگر خالی بماند خودکار ساخته می‌شود">
                    </label>
                    <div class="mychat-admin-inline-actions">
                        <button type="button" class="mychat-secondary-btn" data-admin-generate-password>تولید رمز</button>
                        <button type="button" class="mychat-secondary-btn" data-admin-copy-password>کپی رمز</button>
                        <button type="submit" class="mychat-primary-btn mychat-admin-submit-btn">ریست رمز</button>
                    </div>
                </form>

                <div class="mychat-admin-inline-actions mychat-admin-danger-row">
                    <button type="button" class="mychat-secondary-btn mychat-admin-danger-btn" data-admin-delete-user="${user.id}" data-admin-delete-username="${escapeHtml(user.username)}" ${user.is_protected_admin ? "disabled" : ""}>حذف کاربر</button>
                </div>
            </article>
        `).join("");

        renderAdminPagination(
            elements.adminUsersPagination,
            state.admin.userPage,
            state.admin.userTotalPages,
            state.admin.userTotal,
            "data-admin-users-page"
        );
    }

    function renderAdminLogs() {
        if (!elements.adminLogList || !elements.adminLogsPagination) {
            return;
        }

        if (!isCurrentUserChatAdmin()) {
            elements.adminLogList.innerHTML = "";
            elements.adminLogsPagination.innerHTML = "";
            return;
        }

        if (!state.admin.logs.length) {
            elements.adminLogList.innerHTML = '<div class="mychat-admin-empty">هنوز گزارشی ثبت نشده است.</div>';
            renderAdminPagination(elements.adminLogsPagination, 1, 1, 0, "data-admin-logs-page");
            return;
        }

        elements.adminLogList.innerHTML = state.admin.logs.map((log) => `
            <article class="mychat-admin-log-item">
                <div class="mychat-admin-log-head">
                    <strong>${getAdminActionLabel(log.action)}</strong>
                    <span>${formatExactTime(log.created_at)}</span>
                </div>
                <p>${escapeHtml(getAdminLogSummary(log))}</p>
                <small>انجام‌دهنده: ${escapeHtml(log.admin_username || "-")}</small>
            </article>
        `).join("");

        renderAdminPagination(
            elements.adminLogsPagination,
            state.admin.logPage,
            state.admin.logTotalPages,
            state.admin.logTotal,
            "data-admin-logs-page"
        );
    }

    function renderAdminPanelVisibility() {
        if (!elements.adminPanel) {
            return;
        }

        const isAdmin = isCurrentUserChatAdmin();
        elements.adminPanel.classList.toggle("is-hidden", !isAdmin);

        if (!isAdmin) {
            resetAdminPanelState();
            return;
        }

        if (elements.adminSearchInput) {
            elements.adminSearchInput.value = state.admin.search;
        }

        renderAdminUsers();
        renderAdminLogs();
    }

    async function loadAdminUsers(page = state.admin.userPage || 1) {
        if (!isCurrentUserChatAdmin()) {
            return;
        }

        setStatusMessage(elements.adminUsersStatus, "در حال بارگذاری کاربران...");

        try {
            const params = new URLSearchParams({
                user_id: String(state.userId),
                page: String(page),
                per_page: "8",
            });

            if (state.admin.search) {
                params.set("search", state.admin.search);
            }

            const data = await request(`admin/users?${params.toString()}`, {
                method: "GET",
                headers: getHeaders(),
            });

            state.admin.users = data.users || [];
            state.admin.userPage = Number(data.pagination?.page || 1);
            state.admin.userTotalPages = Number(data.pagination?.total_pages || 1);
            state.admin.userTotal = Number(data.pagination?.total || 0);
            renderAdminUsers();
            setStatusMessage(elements.adminUsersStatus, state.admin.userTotal ? `جمعا ${state.admin.userTotal} کاربر پیدا شد.` : "", "success");
        } catch (error) {
            setStatusMessage(elements.adminUsersStatus, error.message || settings.strings.networkError);
        }
    }

    async function loadAdminLogs(page = state.admin.logPage || 1) {
        if (!isCurrentUserChatAdmin()) {
            return;
        }

        setStatusMessage(elements.adminLogsStatus, "در حال بارگذاری گزارش‌ها...");

        try {
            const params = new URLSearchParams({
                user_id: String(state.userId),
                page: String(page),
                per_page: "8",
            });

            const data = await request(`admin/logs?${params.toString()}`, {
                method: "GET",
                headers: getHeaders(),
            });

            state.admin.logs = data.logs || [];
            state.admin.logPage = Number(data.pagination?.page || 1);
            state.admin.logTotalPages = Number(data.pagination?.total_pages || 1);
            state.admin.logTotal = Number(data.pagination?.total || 0);
            renderAdminLogs();
            setStatusMessage(elements.adminLogsStatus, state.admin.logTotal ? `جمعا ${state.admin.logTotal} گزارش ثبت شده است.` : "", "success");
        } catch (error) {
            setStatusMessage(elements.adminLogsStatus, error.message || settings.strings.networkError);
        }
    }

    async function refreshAdminData(userPage = state.admin.userPage || 1, logPage = state.admin.logPage || 1) {
        if (!isCurrentUserChatAdmin()) {
            return;
        }

        await Promise.all([
            loadAdminUsers(userPage),
            loadAdminLogs(logPage),
        ]);
    }

    function escapeHtml(text) {
        const node = document.createElement("div");
        node.textContent = text || "";
        return node.innerHTML;
    }

    function parseServerDate(dateValue) {
        const rawValue = String(dateValue || "").trim();

        if (!rawValue) {
            return null;
        }

        const normalizedValue = rawValue.includes("T") ? rawValue : rawValue.replace(" ", "T");
        const looksLikeNaiveMysqlDate = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/.test(normalizedValue);
        const parsedDate = new Date(looksLikeNaiveMysqlDate ? `${normalizedValue}Z` : normalizedValue);

        if (Number.isNaN(parsedDate.getTime())) {
            return null;
        }

        return parsedDate;
    }

    function formatTime(dateValue) {
        const date = parseServerDate(dateValue);

        if (!date) {
            return "";
        }

        return new Intl.DateTimeFormat("fa-IR", {
            hour: "2-digit",
            minute: "2-digit",
            timeZone: appTimeZone,
        }).format(date);
    }

    function formatExactTime(dateValue) {
        const date = parseServerDate(dateValue);

        if (!date) {
            return "";
        }

        return new Intl.DateTimeFormat("fa-IR", {
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
            hour: "2-digit",
            minute: "2-digit",
            timeZone: appTimeZone,
        }).format(date);
    }

    function formatPresenceTime(dateValue) {
        const date = parseServerDate(dateValue);

        if (!date) {
            return "";
        }

        const now = new Date();
        const diffInMs = now.getTime() - date.getTime();
        const diffInMinutes = Math.max(0, Math.floor(diffInMs / (60 * 1000)));

        if (diffInMinutes < 1) {
            return "لحظاتی پیش";
        }

        if (diffInMinutes < 60) {
            return `${new Intl.NumberFormat("fa-IR").format(diffInMinutes)} دقیقه پیش`;
        }

        if (diffInMinutes < 6 * 60) {
            const diffInHours = Math.floor(diffInMinutes / 60);
            return `${new Intl.NumberFormat("fa-IR").format(diffInHours)} ساعت پیش`;
        }

        const dayFormatter = new Intl.DateTimeFormat("en-CA", {
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
            timeZone: appTimeZone,
        });
        const today = dayFormatter.format(new Date());
        const yesterday = dayFormatter.format(new Date(Date.now() - 24 * 60 * 60 * 1000));
        const targetDay = dayFormatter.format(date);

        if (targetDay === today) {
            return `امروز ساعت ${formatTime(dateValue)}`;
        }

        if (targetDay === yesterday) {
            return `دیروز ساعت ${formatTime(dateValue)}`;
        }

        return formatExactTime(dateValue);
    }

    function formatConversationCount(count, label) {
        const normalizedCount = Number(count || 0);
        return `${new Intl.NumberFormat("fa-IR").format(normalizedCount)} ${label}`;
    }

    function getConversationKey(type, recipientId) {
        return type === "direct" ? `direct:${recipientId}` : "global";
    }

    function formatUnreadCount(count) {
        return count > 99 ? "99+" : String(count);
    }

    function getConversationSnapshot(type, recipientId) {
        return state.conversationSnapshots[getConversationKey(type, recipientId)] || null;
    }

    function setConversationSnapshot(type, recipientId, snapshot) {
        const key = getConversationKey(type, recipientId);
        state.conversationSnapshots[key] = {
            ...(state.conversationSnapshots[key] || {}),
            ...(snapshot || {}),
        };
    }

    function getDirectConversationTitle(user) {
        return user?.is_self ? "Saved Messages" : String(user?.username || "گفتگو");
    }

    function getDirectConversationSubtitle(user) {
        if (user?.is_self) {
            return "یادداشت‌ها و پیام‌های شخصی";
        }

        if (user?.is_online) {
            return "الان آنلاین";
        }

        if (user?.last_active_at) {
            return `آخرین بازدید ${formatPresenceTime(user.last_active_at)}`;
        }

        return "آخرین بازدید نامشخص";
    }

    function getGlobalConversationTitle() {
        return "دورهمی";
    }

    function getGlobalConversationRoom() {
        return state.rooms.find((room) => room?.type === "global") || null;
    }

    function getGlobalConversationSubtitle(room = getGlobalConversationRoom()) {
        const memberCount = formatConversationCount(room?.member_count || state.users.length, "عضو");
        const onlineCount = formatConversationCount(room?.online_count || 0, "آنلاین");
        return `${memberCount}، ${onlineCount}`;
    }

    function refreshActiveConversationDetails() {
        if (state.activeConversation.type === "direct") {
            const selectedUser = state.users.find((user) => Number(user.id) === Number(state.activeConversation.recipientId));

            if (!selectedUser) {
                return;
            }

            state.activeConversation = {
                ...state.activeConversation,
                title: getDirectConversationTitle(selectedUser),
                subtitle: getDirectConversationSubtitle(selectedUser),
            };
        } else {
            state.activeConversation = {
                ...state.activeConversation,
                title: getGlobalConversationTitle(),
                subtitle: getGlobalConversationSubtitle(),
            };
        }

        updateConversationHeader();
    }

    function formatRoomTimestamp(dateValue) {
        const date = parseServerDate(dateValue);

        if (!date) {
            return "";
        }

        const dayFormatter = new Intl.DateTimeFormat("en-CA", {
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
            timeZone: appTimeZone,
        });

        if (dayFormatter.format(date) === dayFormatter.format(new Date())) {
            return formatTime(dateValue);
        }

        return new Intl.DateTimeFormat("en-US", {
            month: "short",
            day: "numeric",
            timeZone: appTimeZone,
        }).format(date);
    }

    function formatDaySeparatorLabel(dateValue) {
        const date = parseServerDate(dateValue);

        if (!date) {
            return "";
        }

        const dayFormatter = new Intl.DateTimeFormat("en-CA", {
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
            timeZone: appTimeZone,
        });
        const currentDay = dayFormatter.format(new Date());
        const previousDay = dayFormatter.format(new Date(Date.now() - 24 * 60 * 60 * 1000));
        const targetDay = dayFormatter.format(date);

        if (targetDay === currentDay) {
            return "Today";
        }

        if (targetDay === previousDay) {
            return "Yesterday";
        }

        return new Intl.DateTimeFormat("fa-IR", {
            month: "long",
            day: "numeric",
            timeZone: appTimeZone,
        }).format(date);
    }

    function getConversationPreview(type, recipientId, fallbackText) {
        const snapshot = getConversationSnapshot(type, recipientId);

        if (!snapshot?.summary) {
            return fallbackText;
        }

        return snapshot.outgoing ? `You: ${snapshot.summary}` : snapshot.summary;
    }

    function matchesRoomSearch(title, preview) {
        const query = String(state.roomSearchQuery || "").trim().toLocaleLowerCase();

        if (!query) {
            return true;
        }

        return `${title} ${preview}`.toLocaleLowerCase().includes(query);
    }

    function syncPinnedBar() {
        if (!elements.pinnedBar || !elements.pinnedLabel || !elements.pinnedText) {
            return;
        }

        const snapshot = getConversationSnapshot(state.activeConversation.type, state.activeConversation.recipientId);
        const label = state.activeConversation.type === "global"
            ? "Pinned room info"
            : state.activeConversation.title;
        const text = snapshot?.summary || state.activeConversation.subtitle || "";

        elements.pinnedLabel.textContent = label;
        elements.pinnedText.textContent = text;
        elements.pinnedBar.classList.toggle("is-hidden", !text);
        elements.pinnedBar.setAttribute("aria-hidden", text ? "false" : "true");
    }

    function syncActiveConversationSnapshotFromDom() {
        const renderedMessages = Array.from(elements.messages.querySelectorAll(".mychat-message"));
        const lastMessage = renderedMessages[renderedMessages.length - 1];

        if (!lastMessage) {
            syncPinnedBar();
            return;
        }

        setConversationSnapshot(state.activeConversation.type, state.activeConversation.recipientId, {
            summary: lastMessage.dataset.summary || state.activeConversation.subtitle,
            createdAt: lastMessage.dataset.createdAt || "",
            outgoing: lastMessage.classList.contains("is-sent"),
        });

        renderContacts();
        syncPinnedBar();
    }

    function getAuthorColorSeed(message) {
        const source = String(message.username || message.user_id || "0");
        let hash = 0;

        for (let index = 0; index < source.length; index += 1) {
            hash = ((hash << 5) - hash) + source.charCodeAt(index);
            hash |= 0;
        }

        return colorPalette[Math.abs(hash) % colorPalette.length];
    }

    function getUnreadCountForConversation(type, recipientId) {
        if (type === "direct") {
            const user = state.users.find((item) => Number(item.id) === Number(recipientId));
            return Number(user?.unread_count || 0);
        }

        const room = state.rooms.find((item) => item.type === "global");
        return Number(room?.unread_count || 0);
    }

    function setUnreadCountForConversation(type, recipientId, count) {
        if (type === "direct") {
            state.users = state.users.map((user) => Number(user.id) === Number(recipientId)
                ? { ...user, unread_count: count }
                : user);
            return;
        }

        state.rooms = state.rooms.map((room) => room.type === "global"
            ? { ...room, unread_count: count }
            : room);
    }

    function getConversationQuery() {
        const params = new URLSearchParams({
            user_id: String(state.userId),
            room_type: state.activeConversation.type,
        });

        if (state.activeConversation.type === "direct") {
            params.set("recipient_id", String(state.activeConversation.recipientId));
        }

        return params;
    }

    function getFileNameFromUrl(fileUrl) {
        try {
            const pathname = new URL(fileUrl, window.location.origin).pathname;
            const parts = pathname.split("/");
            return decodeURIComponent(parts[parts.length - 1] || "file");
        } catch (error) {
            const parts = String(fileUrl || "").split("/");
            return decodeURIComponent(parts[parts.length - 1] || "file");
        }
    }

    function getMediaLabel(fileType) {
        if (fileType === "image") {
            return "تصویر";
        }

        if (fileType === "video") {
            return "ویدیو";
        }

        if (fileType === "audio") {
            return "فایل صوتی";
        }

        return "فایل";
    }

    function guessMimeType(fileName, fileType) {
        const extension = String(fileName || "").split(".").pop()?.toLowerCase() || "";
        const mimeMap = {
            jpg: "image/jpeg",
            jpeg: "image/jpeg",
            png: "image/png",
            gif: "image/gif",
            webp: "image/webp",
            bmp: "image/bmp",
            avif: "image/avif",
            mp4: "video/mp4",
            m4v: "video/mp4",
            mov: "video/quicktime",
            webm: "video/webm",
            mkv: "video/x-matroska",
            avi: "video/x-msvideo",
            '3gp': "video/3gpp",
            mp3: "audio/mpeg",
            wav: "audio/wav",
            ogg: "audio/ogg",
            oga: "audio/ogg",
            m4a: "audio/mp4",
            aac: "audio/aac",
            flac: "audio/flac",
            opus: "audio/ogg",
            pdf: "application/pdf",
        };

        if (mimeMap[extension]) {
            return mimeMap[extension];
        }

        if (fileType === "image") {
            return "image/*";
        }

        if (fileType === "video") {
            return "video/*";
        }

        if (fileType === "audio") {
            return "audio/*";
        }

        return "application/octet-stream";
    }

    function encodeDataValue(value) {
        return encodeURIComponent(String(value || ""));
    }

    function decodeDataValue(value) {
        try {
            return decodeURIComponent(String(value || ""));
        } catch (error) {
            return String(value || "");
        }
    }

    async function downloadMedia(fileUrl, fileName) {
        try {
            const response = await fetch(fileUrl, { credentials: "same-origin" });

            if (!response.ok) {
                throw new Error("download_failed");
            }

            const blob = await response.blob();
            const objectUrl = URL.createObjectURL(blob);
            const link = document.createElement("a");
            link.href = objectUrl;
            link.download = fileName || "file";
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(objectUrl), 2000);
        } catch (error) {
            const link = document.createElement("a");
            link.href = fileUrl;
            link.download = fileName || "file";
            link.rel = "noopener noreferrer";
            link.target = "_blank";
            document.body.appendChild(link);
            link.click();
            link.remove();
        }
    }

    function createMediaMarkup(message) {
        if (!message.file_url) {
            return "";
        }

        const fileName = getFileNameFromUrl(message.file_url);
        const mediaLabel = getMediaLabel(message.file_type);
        const mimeType = guessMimeType(fileName, message.file_type);

        if (message.file_type === "image") {
            return `
                <div class="mychat-media mychat-media-image" data-file-url="${message.file_url}" data-file-name="${encodeDataValue(fileName)}" data-file-type="image">
                    <button type="button" class="mychat-media-surface" data-media-open="image" data-media-url="${message.file_url}" data-media-name="${encodeDataValue(fileName)}" aria-label="نمایش تصویر">
                        <img src="${message.file_url}" alt="${escapeHtml(fileName)}" decoding="async">
                    </button>
                </div>
            `;
        }

        if (message.file_type === "video") {
            return `
                <div class="mychat-media mychat-media-video" data-file-url="${message.file_url}" data-file-name="${encodeDataValue(fileName)}" data-file-type="video">
                    <video controls preload="metadata" playsinline>
                        <source src="${message.file_url}" type="${mimeType}">
                        <a href="${message.file_url}" target="_blank" rel="noopener noreferrer">باز کردن ویدیو</a>
                    </video>
                </div>
            `;
        }

        if (message.file_type === "audio") {
            return `
                <div class="mychat-media mychat-media-audio" data-file-url="${message.file_url}" data-file-name="${encodeDataValue(fileName)}" data-file-type="audio">
                    <div class="mychat-file-card-head">
                        <strong>${escapeHtml(fileName)}</strong>
                        <span>${mediaLabel}</span>
                    </div>
                    <audio controls preload="metadata">
                        <source src="${message.file_url}" type="${mimeType}">
                        <a href="${message.file_url}" target="_blank" rel="noopener noreferrer">باز کردن فایل صوتی</a>
                    </audio>
                </div>
            `;
        }

        return `
            <button type="button" class="mychat-file-card mychat-file-card-download" data-direct-download="true" data-file-url="${message.file_url}" data-file-name="${encodeDataValue(fileName)}">
                <div class="mychat-file-card-head">
                    <strong>${escapeHtml(fileName)}</strong>
                    <span>${mediaLabel}</span>
                </div>
            </button>
        `;
    }

    function createFallbackFileCard(fileUrl, fileName, fileType) {
        return `
            <button type="button" class="mychat-file-card mychat-file-card-download" data-direct-download="true" data-file-url="${fileUrl}" data-file-name="${encodeDataValue(fileName)}">
                <div class="mychat-file-card-head">
                    <strong>${escapeHtml(fileName)}</strong>
                    <span>${escapeHtml(getMediaLabel(fileType))}</span>
                </div>
            </button>
        `;
    }

    function closeMediaViewer() {
        if (!elements.mediaViewer) {
            return;
        }

        elements.mediaViewer.classList.add("is-hidden");
        elements.mediaViewer.setAttribute("aria-hidden", "true");
        elements.mediaViewerBody.innerHTML = "";
        elements.mediaViewerTitle.textContent = "رسانه";
        elements.mediaDownload.setAttribute("href", "#");
        elements.mediaDownload.removeAttribute("download");
    }

    function openMediaViewer(type, fileUrl, fileName) {
        if (!elements.mediaViewer || !fileUrl) {
            return;
        }

        let content = `<iframe src="${fileUrl}" title="${escapeHtml(fileName)}" loading="lazy"></iframe>`;
        const mimeType = guessMimeType(fileName, type);

        if (type === "image") {
            content = `<img src="${fileUrl}" alt="${escapeHtml(fileName)}">`;
        } else if (type === "video") {
            content = `<video controls autoplay playsinline><source src="${fileUrl}" type="${mimeType}"><a href="${fileUrl}" target="_blank" rel="noopener noreferrer">باز کردن ویدیو</a></video>`;
        } else if (type === "audio") {
            content = `<div class="mychat-media-viewer-audio"><strong>${escapeHtml(fileName)}</strong><audio controls autoplay preload="metadata"><source src="${fileUrl}" type="${mimeType}"><a href="${fileUrl}" target="_blank" rel="noopener noreferrer">باز کردن فایل صوتی</a></audio></div>`;
        }

        elements.mediaViewerBody.innerHTML = content;
        elements.mediaViewerTitle.textContent = fileName || "رسانه";
        elements.mediaDownload.setAttribute("href", fileUrl);
        elements.mediaDownload.setAttribute("download", fileName || "file");
        elements.mediaDownload.dataset.fileUrl = fileUrl;
        elements.mediaDownload.dataset.fileName = fileName || "file";
        elements.mediaViewer.classList.remove("is-hidden");
        elements.mediaViewer.setAttribute("aria-hidden", "false");
    }

    function getReplySummary(message) {
        if (message.reply_message) {
            return String(message.reply_message).slice(0, 90);
        }

        if (message.reply_file_type === "image") {
            return "تصویر";
        }

        if (message.reply_file_type === "video") {
            return "ویدیو";
        }

        if (message.reply_file_type === "audio") {
            return "فایل صوتی";
        }

        if (message.reply_file_url) {
            return "فایل پیوست";
        }

        return "پیام";
    }

    function getMessageSummary(message) {
        if (message.message) {
            return String(message.message).slice(0, 90);
        }

        if (message.file_type === "image") {
            return "تصویر";
        }

        if (message.file_type === "video") {
            return "ویدیو";
        }

        if (message.file_type === "audio") {
            return "فایل صوتی";
        }

        if (message.file_url) {
            return "فایل پیوست";
        }

        return "پیام";
    }

    function isMessageEditable(message, isMine) {
        if (!isMine) {
            return false;
        }

        return String(message.message || "").trim() !== "" || Boolean(message.file_url);
    }

    function createReplyMarkup(message) {
        if (!message.reply_to_id) {
            return "";
        }

        return `
            <div class="mychat-reply-chip">
                <strong>${escapeHtml(message.reply_username || "پیام قبلی")}</strong>
                <span>${escapeHtml(getReplySummary(message))}</span>
            </div>
        `;
    }

    function createEditedBadgeMarkup(message) {
        if (!message?.edited_at) {
            return "";
        }

        return '<span class="mychat-edited-badge" aria-label="پیام ویرایش شده است">ویرایش شد</span>';
    }

    function getReceiptSummaryText(message) {
        if (state.activeConversation.type === "direct") {
            if (message.is_seen && Array.isArray(message.seen_by) && message.seen_by[0]?.seen_at) {
                return `دیده شد ${formatExactTime(message.seen_by[0].seen_at)}`;
            }

            return message.is_seen ? "دیده شد" : "ارسال شد";
        }

        if (!message.seen_count) {
            return "هنوز کسی این پیام را ندیده است";
        }

        return `${message.seen_count} نفر دیده‌اند`;
    }

    function getSeenNames(message) {
        if (!Array.isArray(message.seen_by)) {
            return [];
        }

        return message.seen_by.map((item) => String(item.username || "")).filter(Boolean);
    }

    function createReceiptStatusMarkup(message, isMine) {
        if (!isMine) {
            return "";
        }

        const statusClass = message.is_seen ? "is-seen" : "is-sent";
        const statusLabel = getReceiptSummaryText(message);
        const ticks = message.is_seen
            ? '<span class="mychat-read-tick first">✓</span><span class="mychat-read-tick second">✓</span>'
            : '<span class="mychat-read-tick single">✓</span>';

        return `<span class="mychat-read-status ${statusClass}" title="${escapeHtml(statusLabel)}" aria-label="${escapeHtml(statusLabel)}">${ticks}</span>`;
    }

    function createReceiptViewerTriggerMarkup(message, isMine) {
        return "";
    }

    function createMessageEditTriggerMarkup(message, isMine) {
        return "";
    }

    function updateMessageReceipt(messageId, receipt) {
        const messageItem = elements.messages.querySelector(`[data-id="${String(messageId)}"]`);

        if (!messageItem || !messageItem.classList.contains("is-sent")) {
            return;
        }

        state.messageReceipts[String(messageId)] = {
            ...receipt,
            id: Number(messageId),
        };

        const meta = messageItem.querySelector(".mychat-message-meta");
        if (meta) {
            const existingStatus = meta.querySelector(".mychat-read-status");
            const statusMarkup = createReceiptStatusMarkup(receipt, true);
            const timeNode = meta.querySelector(".mychat-time");

            if (existingStatus) {
                existingStatus.remove();
            }

            if (statusMarkup) {
                if (timeNode) {
                    timeNode.insertAdjacentHTML("afterend", statusMarkup);
                } else {
                    meta.insertAdjacentHTML("beforeend", statusMarkup);
                }
            }
        }
    }

    function updateRenderedMessageContent(messageId, nextText, editedAt) {
        const messageItem = elements.messages.querySelector(`[data-id="${String(messageId)}"]`);

        if (!messageItem || !messageItem.classList.contains("is-sent")) {
            return;
        }

        const normalizedText = String(nextText || "");
        let textNode = messageItem.querySelector(".mychat-text");
        const meta = messageItem.querySelector(".mychat-message-meta");

        if (normalizedText) {
            if (!textNode) {
                textNode = document.createElement("p");
                textNode.className = "mychat-text";
                if (meta) {
                    messageItem.insertBefore(textNode, meta);
                } else {
                    messageItem.appendChild(textNode);
                }
            }

            textNode.textContent = normalizedText;
            messageItem.dataset.summary = normalizedText.slice(0, 90);
        } else if (textNode) {
            textNode.remove();
        }

        messageItem.dataset.editedAt = editedAt || "";

        if (meta) {
            const existingEditedBadge = meta.querySelector(".mychat-edited-badge");

            if (existingEditedBadge) {
                existingEditedBadge.remove();
            }

            const editedBadgeMarkup = createEditedBadgeMarkup({ edited_at: editedAt });

            if (editedBadgeMarkup) {
                const timeNode = meta.querySelector(".mychat-time");

                if (timeNode) {
                    timeNode.insertAdjacentHTML("afterend", editedBadgeMarkup);
                } else {
                    meta.insertAdjacentHTML("beforeend", editedBadgeMarkup);
                }
            }
        }

        applyMessageGrouping();
        syncActiveConversationSnapshotFromDom();
    }

    function applyReceipts(receipts) {
        if (!receipts || typeof receipts !== "object") {
            return;
        }

        Object.entries(receipts).forEach(([messageId, receipt]) => {
            updateMessageReceipt(messageId, receipt || {});
        });
    }

    function closeReceiptViewer() {
        if (!elements.receiptViewer) {
            return;
        }

        elements.receiptViewer.classList.add("is-hidden");
        elements.receiptViewer.setAttribute("aria-hidden", "true");
        elements.receiptViewerTitle.textContent = "جزئیات سین";
        elements.receiptViewerBody.innerHTML = "";
    }

    function closeMessageActionViewer() {
        if (!elements.messageActionsViewer) {
            return;
        }

        elements.messageActionsViewer.classList.add("is-hidden");
        elements.messageActionsViewer.setAttribute("aria-hidden", "true");
        elements.messageActionsList.innerHTML = "";
        state.messageActionTargetId = 0;
        clearReceiptSelection();
    }

    function openMessageActionViewer(messageItem) {
        if (!elements.messageActionsViewer || !messageItem || !messageItem.classList.contains("is-sent")) {
            return;
        }

        const messageId = Number(messageItem.dataset.id || 0);

        if (messageId <= 0) {
            return;
        }

        const text = messageItem.querySelector(".mychat-text")?.textContent || "";
        const canEdit = String(text).trim() !== "" || Boolean(messageItem.querySelector(".mychat-media, .mychat-file-card"));
        const actions = [];

        if (canEdit) {
            actions.push({
                type: "edit",
                label: "ویرایش پیام",
                description: "متن همین پیام را عوض کن.",
            });
        }

        actions.push({
            type: "info",
            label: "اطلاعات پیام",
            description: state.activeConversation.type === "direct" ? "زمان ارسال و دیده‌شدن پیام را ببین." : "فهرست افرادی که پیام را دیده‌اند ببین.",
        });

        if (actions.length === 0) {
            return;
        }

        state.messageActionTargetId = messageId;
        toggleReceiptSelection(messageItem);
        elements.messageActionsTitle.textContent = "عملیات پیام";
        elements.messageActionsSubtitle.textContent = messageItem.dataset.summary || "پیام انتخاب شده";
        elements.messageActionsList.innerHTML = actions.map((action) => `
            <button type="button" class="mychat-message-action-btn" data-message-action="${action.type}">
                <strong>${escapeHtml(action.label)}</strong>
                <span>${escapeHtml(action.description)}</span>
            </button>
        `).join("");
        elements.messageActionsViewer.classList.remove("is-hidden");
        elements.messageActionsViewer.setAttribute("aria-hidden", "false");
    }

    function isEditingMessage() {
        return Boolean(state.editTarget && state.editTarget.id);
    }

    function syncComposerMode() {
        const isEditing = isEditingMessage();

        if (elements.attachmentInput) {
            elements.attachmentInput.disabled = isEditing;
        }

        if (elements.fileButton) {
            elements.fileButton.classList.toggle("is-disabled", isEditing);
            elements.fileButton.setAttribute("aria-disabled", isEditing ? "true" : "false");
        }

        if (elements.messageInput) {
            elements.messageInput.placeholder = isEditing ? "متن ویرایش‌شده را بنویسید" : "پیام خود رو بنویسید";
        }
    }

    function clearEditTarget() {
        state.editTarget = null;

        if (elements.editPreview) {
            elements.editPreview.classList.add("is-hidden");
            elements.editPreview.innerHTML = "";
        }

        syncComposerMode();
    }

    function setEditTarget(editTarget) {
        if (!editTarget) {
            clearEditTarget();
            return;
        }

        clearReplyTarget();
        elements.attachmentInput.value = "";
        renderAttachmentPreview(null);
        state.editTarget = editTarget;

        if (elements.editPreview) {
            elements.editPreview.innerHTML = `
                <div class="mychat-edit-preview-copy">
                    <strong>ویرایش پیام</strong>
                    <span>${escapeHtml(editTarget.summary || "پیام")}</span>
                </div>
                <button type="button" class="mychat-icon-btn mychat-edit-cancel" aria-label="لغو ویرایش">×</button>
            `;
            elements.editPreview.classList.remove("is-hidden");
            elements.editPreview.querySelector("button").addEventListener("click", () => {
                clearEditTarget();
                elements.messageInput.value = "";
                resizeComposer();
            }, { once: true });
        }

        elements.messageInput.value = editTarget.message || "";
        resizeComposer();
        syncComposerMode();
        elements.messageInput.focus();
        elements.messageInput.setSelectionRange(elements.messageInput.value.length, elements.messageInput.value.length);
    }

    function clearReceiptSelection() {
        elements.messages.querySelectorAll(".mychat-message.is-receipt-selected").forEach((messageItem) => {
            messageItem.classList.remove("is-receipt-selected");
        });
    }

    function toggleReceiptSelection(messageItem) {
        if (!messageItem || !messageItem.classList.contains("is-sent")) {
            clearReceiptSelection();
            return;
        }

        const shouldSelect = !messageItem.classList.contains("is-receipt-selected");
        clearReceiptSelection();

        if (shouldSelect) {
            messageItem.classList.add("is-receipt-selected");
        }
    }

    function createReceiptViewerMarkup(receipt) {
        const seenBy = Array.isArray(receipt?.seen_by) ? receipt.seen_by : [];

        if (seenBy.length === 0) {
            return '<div class="mychat-receipt-empty">هنوز کسی این پیام را ندیده است.</div>';
        }

        return `
            <div class="mychat-receipt-summary">
                <strong>${state.activeConversation.type === "direct" ? "پیام توسط طرف مقابل دیده شده است" : `این پیام را ${seenBy.length} نفر دیده‌اند`}</strong>
                <span>${state.activeConversation.type === "direct" ? "زمان دقیق مشاهده در ادامه آمده است." : "فهرست زیر بر اساس اطلاعات سین ثبت‌شده نمایش داده می‌شود."}</span>
            </div>
            <div class="mychat-receipt-list">
                ${seenBy.map((item) => `
                    <div class="mychat-receipt-item">
                        <div class="mychat-receipt-user">
                            <strong>${escapeHtml(item.username || "کاربر")}</strong>
                            <span>${escapeHtml(formatExactTime(item.seen_at) || "زمان ثبت نشده")}</span>
                        </div>
                        <span class="mychat-receipt-badge">${state.activeConversation.type === "direct" ? "✓✓" : "دیده"}</span>
                    </div>
                `).join("")}
            </div>
        `;
    }

    function openReceiptViewer(messageId) {
        if (!elements.receiptViewer) {
            return;
        }

        const receipt = state.messageReceipts[String(messageId)] || null;
        const messageItem = elements.messages.querySelector(`[data-id="${String(messageId)}"]`);

        if (!receipt || !messageItem || !messageItem.classList.contains("is-sent")) {
            return;
        }

    closeMessageActionViewer();

        elements.receiptViewerTitle.textContent = state.activeConversation.type === "direct" ? "زمان دیده شدن" : "چه کسانی پیام را دیده‌اند";
        elements.receiptViewerBody.innerHTML = createReceiptViewerMarkup(receipt);
        elements.receiptViewer.classList.remove("is-hidden");
        elements.receiptViewer.setAttribute("aria-hidden", "false");
    }

    function activateReplyFromMessage(messageItem) {
        if (!messageItem) {
            return;
        }

        setReplyTarget({
            id: Number(messageItem.dataset.id || 0),
            username: messageItem.dataset.username || "پیام",
            summary: messageItem.dataset.summary || "پیام",
        });
        messageItem.classList.remove("is-swiping");
        messageItem.style.transform = "";
        elements.messageInput.focus();
    }

    function resetSwipeGesture() {
        if (state.swipeGesture?.longPressTimer) {
            window.clearTimeout(state.swipeGesture.longPressTimer);
        }

        if (state.swipeGesture?.messageItem) {
            state.swipeGesture.messageItem.classList.remove("is-swiping");
            state.swipeGesture.messageItem.style.transform = "";
        }

        state.swipeGesture = null;
    }

    function getTouchPoint(event) {
        if (event.touches && event.touches.length > 0) {
            return event.touches[0];
        }

        if (event.changedTouches && event.changedTouches.length > 0) {
            return event.changedTouches[0];
        }

        return null;
    }

    function handleSwipeStart(event) {
        const point = getTouchPoint(event);
        const messageItem = event.target.closest(".mychat-message");

        if (!point || !messageItem) {
            resetSwipeGesture();
            return;
        }

        state.swipeGesture = {
            messageItem,
            startX: point.clientX,
            startY: point.clientY,
            deltaX: 0,
            hasLockedDirection: false,
            isHorizontal: false,
            longPressTimer: messageItem.classList.contains("is-sent")
                ? window.setTimeout(() => {
                    if (Number(messageItem.dataset.id || 0) > 0) {
                        state.swipeGesture = null;
                        messageItem.classList.remove("is-swiping");
                        messageItem.style.transform = "";
                        openMessageActionViewer(messageItem);
                    }
                }, 420)
                : null,
        };
    }

    function handleSwipeMove(event) {
        if (!state.swipeGesture) {
            return;
        }

        const point = getTouchPoint(event);

        if (!point) {
            return;
        }

        const deltaX = point.clientX - state.swipeGesture.startX;
        const deltaY = point.clientY - state.swipeGesture.startY;

        if (state.swipeGesture.longPressTimer && (Math.abs(deltaX) > 8 || Math.abs(deltaY) > 8)) {
            window.clearTimeout(state.swipeGesture.longPressTimer);
            state.swipeGesture.longPressTimer = null;
        }

        if (!state.swipeGesture.hasLockedDirection) {
            if (Math.abs(deltaX) < 8 && Math.abs(deltaY) < 8) {
                return;
            }

            state.swipeGesture.hasLockedDirection = true;
            state.swipeGesture.isHorizontal = Math.abs(deltaX) > Math.abs(deltaY) && deltaX < 0;

            if (!state.swipeGesture.isHorizontal) {
                resetSwipeGesture();
                return;
            }
        }

        if (!state.swipeGesture.isHorizontal) {
            return;
        }

        event.preventDefault();
        state.swipeGesture.deltaX = Math.max(deltaX, -88);
        state.swipeGesture.messageItem.classList.add("is-swiping");
        state.swipeGesture.messageItem.style.transform = `translateX(${state.swipeGesture.deltaX}px)`;
    }

    function handleSwipeEnd() {
        if (!state.swipeGesture) {
            return;
        }

        if (state.swipeGesture.longPressTimer) {
            window.clearTimeout(state.swipeGesture.longPressTimer);
            state.swipeGesture.longPressTimer = null;
        }

        const shouldReply = state.swipeGesture.isHorizontal && state.swipeGesture.deltaX <= -56;
        const messageItem = state.swipeGesture.messageItem;

        resetSwipeGesture();

        if (shouldReply) {
            activateReplyFromMessage(messageItem);
        }
    }

    function clearReplyTarget() {
        state.replyTarget = null;

        if (!elements.replyPreview) {
            return;
        }

        elements.replyPreview.classList.add("is-hidden");
        elements.replyPreview.innerHTML = "";
    }

    function setReplyTarget(replyTarget) {
        clearEditTarget();
        state.replyTarget = replyTarget;

        if (!elements.replyPreview || !replyTarget) {
            return;
        }

        elements.replyPreview.innerHTML = `
            <div class="mychat-reply-preview-copy">
                <strong>پاسخ به ${escapeHtml(replyTarget.username)}</strong>
                <span>${escapeHtml(replyTarget.summary)}</span>
            </div>
            <button type="button" class="mychat-icon-btn mychat-reply-cancel" aria-label="لغو ریپلای">×</button>
        `;
        elements.replyPreview.classList.remove("is-hidden");
        elements.replyPreview.querySelector("button").addEventListener("click", clearReplyTarget, { once: true });
    }

    function renderEmpty() {
        const loaderMarkup = elements.historyLoader ? elements.historyLoader.outerHTML : '<div class="mychat-history-loader is-hidden" id="mychat-history-loader">در حال بارگذاری پیام‌های قبلی...</div>';
        elements.messages.innerHTML = `${loaderMarkup}<div class="mychat-empty">برای این گفتگو هنوز پیامی ثبت نشده است.</div>`;
        elements.historyLoader = document.getElementById("mychat-history-loader");
        syncPinnedBar();
    }

    function applyDaySeparators() {
        elements.messages.querySelectorAll(".mychat-day-separator").forEach((node) => {
            node.remove();
        });

        let previousDayLabel = "";

        Array.from(elements.messages.querySelectorAll(".mychat-message")).forEach((messageItem) => {
            const nextLabel = formatDaySeparatorLabel(messageItem.dataset.createdAt || "");

            if (!nextLabel || nextLabel === previousDayLabel) {
                return;
            }

            const separator = document.createElement("div");
            separator.className = "mychat-day-separator";
            separator.textContent = nextLabel;
            elements.messages.insertBefore(separator, messageItem);
            previousDayLabel = nextLabel;
        });
    }

    function applyMessageGrouping() {
        const messageItems = Array.from(elements.messages.querySelectorAll(".mychat-message"));
        let previousMessageItem = null;

        messageItems.forEach((messageItem) => {
            const isSent = messageItem.classList.contains("is-sent");
            let hideAuthor = state.activeConversation.type !== "global" || isSent;
            let grouped = false;

            if (!hideAuthor && previousMessageItem) {
                const sameSender = previousMessageItem.classList.contains("is-received")
                    && previousMessageItem.dataset.userId === messageItem.dataset.userId;
                const previousDate = parseServerDate(previousMessageItem.dataset.createdAt);
                const currentDate = parseServerDate(messageItem.dataset.createdAt);
                const closeInTime = previousDate && currentDate
                    ? currentDate.getTime() - previousDate.getTime() <= (5 * 60 * 1000)
                    : false;

                if (sameSender && closeInTime) {
                    hideAuthor = true;
                    grouped = true;
                }
            }

            messageItem.classList.toggle("is-author-hidden", hideAuthor);
            messageItem.classList.toggle("is-grouped", grouped);
            previousMessageItem = messageItem;
        });
    }

    function setHistoryLoaderVisible(visible) {
        if (!elements.historyLoader) {
            return;
        }

        elements.historyLoader.classList.toggle("is-hidden", !visible);
    }

    function updateHistoryState(messages, replace, prepend, hasMore) {
        if (!Array.isArray(messages) || messages.length === 0) {
            if (replace) {
                state.oldestId = 0;
                state.lastId = 0;
                state.hasOlderMessages = false;
            } else if (typeof hasMore === "boolean") {
                state.hasOlderMessages = hasMore;
            }

            return;
        }

        const firstId = Number(messages[0].id) || 0;
        const lastId = Number(messages[messages.length - 1].id) || 0;

        if (replace) {
            state.oldestId = firstId;
            state.lastId = lastId;
        } else if (prepend) {
            state.oldestId = state.oldestId ? Math.min(state.oldestId, firstId) : firstId;
            state.lastId = Math.max(state.lastId, lastId);
        } else {
            state.oldestId = state.oldestId ? Math.min(state.oldestId, firstId) : firstId;
            state.lastId = Math.max(state.lastId, lastId);
        }

        if (typeof hasMore === "boolean") {
            state.hasOlderMessages = hasMore;
        }
    }

    function scrollToBottom(force) {
        const distance = elements.messages.scrollHeight - elements.messages.scrollTop - elements.messages.clientHeight;

        if (force || distance < 160) {
            requestAnimationFrame(() => {
                elements.messages.scrollTop = elements.messages.scrollHeight;
            });
        }
    }

    function renderMessages(messages, replace, prepend = false, hasMore = null) {
        if (!Array.isArray(messages)) {
            return;
        }

        const previousScrollHeight = elements.messages.scrollHeight;
        const previousScrollTop = elements.messages.scrollTop;
        const loaderElement = elements.historyLoader;

        if (replace) {
            elements.messages.innerHTML = "";
            if (loaderElement) {
                elements.messages.appendChild(loaderElement);
                elements.historyLoader = loaderElement;
            }
        } else if (elements.messages.querySelector(".mychat-empty")) {
            elements.messages.innerHTML = "";
            if (loaderElement) {
                elements.messages.appendChild(loaderElement);
                elements.historyLoader = loaderElement;
            }
        }

        if (replace && messages.length === 0) {
            updateHistoryState([], true, false, false);
            renderEmpty();
            return;
        }

        const fragment = document.createDocumentFragment();

        messages.forEach((message) => {
            if (!replace && elements.messages.querySelector(`[data-id="${String(message.id)}"]`)) {
                state.lastId = Math.max(state.lastId, Number(message.id) || 0);
                return;
            }

            const item = document.createElement("article");
            const isMine = Number(message.user_id) === state.userId;
            const authorColor = isMine ? "var(--mychat-accent-dark)" : getAuthorColorSeed(message);
            item.className = `mychat-message ${isMine ? "is-sent" : "is-received"}`;
            item.dataset.id = String(message.id);
            item.dataset.username = isMine ? "شما" : String(message.username || `کاربر ${message.user_id}`);
            item.dataset.summary = getMessageSummary(message);
            item.dataset.userId = String(message.user_id || 0);
            item.dataset.createdAt = String(message.created_at || "");
            item.dataset.editedAt = String(message.edited_at || "");

            item.innerHTML = `
                <div class="mychat-message-head">
                    <span class="mychat-author" style="--mychat-author-color: ${authorColor}">${escapeHtml(isMine ? "شما" : message.username || `کاربر ${message.user_id}`)}</span>
                </div>
                ${createReplyMarkup(message)}
                ${createMediaMarkup(message)}
                ${message.message ? `<p class="mychat-text">${escapeHtml(message.message)}</p>` : ""}
                <div class="mychat-message-meta ${isMine ? "is-sent" : "is-received"}">
                    <time class="mychat-time">${escapeHtml(formatTime(message.created_at))}</time>
                    ${createReceiptStatusMarkup(message, isMine)}
                    ${createEditedBadgeMarkup(message)}
                    ${createReceiptViewerTriggerMarkup(message, isMine)}
                    ${createMessageEditTriggerMarkup(message, isMine)}
                </div>
            `;

            fragment.appendChild(item);
        });

        if (prepend) {
            if (elements.historyLoader) {
                elements.messages.insertBefore(fragment, elements.historyLoader.nextSibling);
            } else {
                elements.messages.prepend(fragment);
            }
            requestAnimationFrame(() => {
                const nextScrollHeight = elements.messages.scrollHeight;
                elements.messages.scrollTop = nextScrollHeight - previousScrollHeight + previousScrollTop;
            });
        } else {
            elements.messages.appendChild(fragment);
        }

        updateHistoryState(messages, replace, prepend, hasMore);
        applyReceipts(Object.fromEntries(messages.filter((message) => Number(message.user_id) === state.userId).map((message) => [String(message.id), message])));
        applyMessageGrouping();
        applyDaySeparators();

        const latestMessage = messages[messages.length - 1];
        if (latestMessage) {
            setConversationSnapshot(state.activeConversation.type, state.activeConversation.recipientId, {
                summary: getMessageSummary(latestMessage),
                createdAt: latestMessage.created_at || "",
                outgoing: Number(latestMessage.user_id) === state.userId,
            });
        }

        syncActiveConversationSnapshotFromDom();

        if (!prepend) {
            scrollToBottom(replace || messages.length > 0);
        }
    }

    async function loadLatestMessages() {
        const params = getConversationQuery();
        params.set("last_id", String(state.lastId));
        params.set("loaded_from_id", String(state.oldestId || state.lastId || 0));
        params.set("loaded_to_id", String(state.lastId || 0));
        params.set("seen_marker", state.seenMarker || "");
        params.set("timeout", "0");

        const data = await request(`messages?${params.toString()}`, {
            method: "GET",
            headers: getHeaders(),
        });

        renderMessages(data.messages || [], false, false, data.has_more);
        state.seenMarker = data.seen_marker || state.seenMarker;
        applyReceipts(data.receipts || {});
    }

    async function loadOlderMessages() {
        if (!state.token || !state.oldestId || !state.hasOlderMessages || state.isLoadingOlderMessages) {
            return;
        }

        state.isLoadingOlderMessages = true;
        setHistoryLoaderVisible(true);

        try {
            const params = getConversationQuery();
            params.set("before_id", String(state.oldestId));
            params.set("loaded_from_id", String(state.oldestId || 0));
            params.set("loaded_to_id", String(state.lastId || 0));
            const data = await request(`messages?${params.toString()}`, {
                method: "GET",
                headers: getHeaders(),
            });

            renderMessages(data.messages || [], false, true, data.has_more);
            state.seenMarker = data.seen_marker || state.seenMarker;
            applyReceipts(data.receipts || {});
        } finally {
            state.isLoadingOlderMessages = false;
            setHistoryLoaderVisible(false);
        }
    }

    function renderContacts() {
        const items = [];
        const activeKey = getConversationKey(state.activeConversation.type, state.activeConversation.recipientId);
        const globalUnreadCount = getUnreadCountForConversation("global", 0);

        const globalTitle = getGlobalConversationTitle();
        const globalPreview = getConversationPreview("global", 0, getGlobalConversationSubtitle());
        const globalSnapshot = getConversationSnapshot("global", 0);

        if (matchesRoomSearch(globalTitle, globalPreview)) {
            items.push(`
                <button type="button" class="mychat-room-item ${activeKey === "global" ? "is-active" : ""}" data-type="global" data-recipient-id="0">
                    <span class="mychat-room-avatar mychat-room-avatar-global">#</span>
                    <span class="mychat-room-body">
                        <span class="mychat-room-row">
                            <strong>${escapeHtml(globalTitle)}</strong>
                            <span class="mychat-room-time">${escapeHtml(formatRoomTimestamp(globalSnapshot?.createdAt || ""))}</span>
                        </span>
                        <span class="mychat-room-row">
                            <small>${escapeHtml(globalPreview)}</small>
                            ${globalUnreadCount > 0 ? `<span class="mychat-room-badge" aria-label="${formatUnreadCount(globalUnreadCount)} پیام نخوانده">${formatUnreadCount(globalUnreadCount)}</span>` : ""}
                        </span>
                    </span>
                </button>
            `);
        }

        const sortedUsers = [...state.users].sort((leftUser, rightUser) => {
            const leftSnapshot = getConversationSnapshot("direct", Number(leftUser.id));
            const rightSnapshot = getConversationSnapshot("direct", Number(rightUser.id));
            const leftTime = parseServerDate(leftSnapshot?.createdAt || "")?.getTime() || 0;
            const rightTime = parseServerDate(rightSnapshot?.createdAt || "")?.getTime() || 0;

            if (leftUser.is_self !== rightUser.is_self) {
                return leftUser.is_self ? -1 : 1;
            }

            if (leftTime !== rightTime) {
                return rightTime - leftTime;
            }

            return String(leftUser.username || "").localeCompare(String(rightUser.username || ""), "fa");
        });

        sortedUsers.forEach((user) => {
            const roomKey = getConversationKey("direct", Number(user.id));
            const initial = String(user.username || "?").charAt(0).toUpperCase();
            const unreadCount = Number(user.unread_count || 0);
            const title = getDirectConversationTitle(user);
            const subtitle = getConversationPreview("direct", Number(user.id), getDirectConversationSubtitle(user));
            const snapshot = getConversationSnapshot("direct", Number(user.id));

            if (!matchesRoomSearch(title, subtitle)) {
                return;
            }

            items.push(`
                <button type="button" class="mychat-room-item ${activeKey === roomKey ? "is-active" : ""}" data-type="direct" data-recipient-id="${user.id}">
                    <span class="mychat-room-avatar ${user.is_self ? "mychat-room-avatar-self" : ""}">${escapeHtml(user.is_self ? "★" : initial)}</span>
                    <span class="mychat-room-body">
                        <span class="mychat-room-row">
                            <strong>${escapeHtml(title)}</strong>
                            <span class="mychat-room-time">${escapeHtml(formatRoomTimestamp(snapshot?.createdAt || ""))}</span>
                        </span>
                        <span class="mychat-room-row">
                            <small>${escapeHtml(subtitle)}</small>
                            ${unreadCount > 0 ? `<span class="mychat-room-badge" aria-label="${formatUnreadCount(unreadCount)} پیام نخوانده">${formatUnreadCount(unreadCount)}</span>` : ""}
                        </span>
                    </span>
                </button>
            `);
        });

        elements.roomList.innerHTML = items.length > 0
            ? items.join("")
            : '<div class="mychat-room-empty">گفتگویی با این جستجو پیدا نشد.</div>';
    }

    async function loadContacts() {
        if (state.isRefreshingContacts || !state.token) {
            return;
        }

        state.isRefreshingContacts = true;

        try {
            const data = await request(`contacts?user_id=${state.userId}`, {
                method: "GET",
                headers: getHeaders(),
            });

            state.rooms = (data.rooms || []).map((room) => ({
                ...room,
                member_count: Number(room.member_count || 0),
                online_count: Number(room.online_count || 0),
                unread_count: Number(room.unread_count || 0),
            }));
            state.users = (data.users || []).map((user) => ({
                ...user,
                is_online: Boolean(user.is_online),
                unread_count: Number(user.unread_count || 0),
            }));
            refreshActiveConversationDetails();
            setUnreadCountForConversation(state.activeConversation.type, state.activeConversation.recipientId, 0);
            renderContacts();
        } finally {
            state.isRefreshingContacts = false;
        }
    }

    async function markConversationSeen() {
        if (!state.token || state.lastId <= 0) {
            setUnreadCountForConversation(state.activeConversation.type, state.activeConversation.recipientId, 0);
            renderContacts();
            return;
        }

        await request("seen", {
            method: "POST",
            headers: { ...getHeaders({ "Content-Type": "application/json" }) },
            body: JSON.stringify({
                user_id: state.userId,
                room_type: state.activeConversation.type,
                recipient_id: state.activeConversation.recipientId,
                last_seen_id: state.lastId,
            }),
        });

        setUnreadCountForConversation(state.activeConversation.type, state.activeConversation.recipientId, 0);
        renderContacts();
    }

    function updateConversationHeader() {
        if (elements.headerTitle) {
            elements.headerTitle.textContent = state.activeConversation.title;
        }

        if (elements.headerSubtitle) {
            elements.headerSubtitle.textContent = state.activeConversation.subtitle;
        }

        if (elements.avatarLetter) {
            elements.avatarLetter.textContent = String(state.activeConversation.title || "G").charAt(0).toUpperCase();
        }

        syncPinnedBar();
    }

    async function loadInitialMessages() {
        const params = getConversationQuery();
        params.set("loaded_from_id", String(state.oldestId || 0));
        params.set("loaded_to_id", String(state.lastId || 0));
        const data = await request(`messages?${params.toString()}`, {
            method: "GET",
            headers: getHeaders(),
        });

        state.lastId = 0;
        state.oldestId = 0;
        state.hasOlderMessages = false;
        renderMessages(data.messages || [], true, false, data.has_more);
        state.seenMarker = data.seen_marker || "";
        applyReceipts(data.receipts || {});
        setHistoryLoaderVisible(false);
        await markConversationSeen();
    }

    async function switchConversation(type, recipientId) {
        stopPolling();
        state.lastId = 0;
        state.seenMarker = "";
        state.messageReceipts = {};
        closeMessageActionViewer();
        closeReceiptViewer();
        clearReplyTarget();
        clearEditTarget();

        if (type === "direct") {
            const selectedUser = state.users.find((user) => Number(user.id) === Number(recipientId));

            if (!selectedUser) {
                return;
            }

            state.activeConversation = {
                type: "direct",
                recipientId: Number(selectedUser.id),
                title: getDirectConversationTitle(selectedUser),
                subtitle: getDirectConversationSubtitle(selectedUser),
            };
        } else {
            state.activeConversation = {
                type: "global",
                recipientId: 0,
                title: getGlobalConversationTitle(),
                subtitle: getGlobalConversationSubtitle(getGlobalConversationRoom()),
            };
        }

        updateConversationHeader();
        renderContacts();
        closeSidebar();
        await loadInitialMessages();
        pollMessages();
    }

    async function pollMessages() {
        if (!state.token || state.isPolling) {
            return;
        }

        state.isPolling = true;
        state.pollAbortController = new AbortController();

        try {
            const params = getConversationQuery();
            params.set("last_id", String(state.lastId));
            params.set("loaded_from_id", String(state.oldestId || state.lastId || 0));
            params.set("loaded_to_id", String(state.lastId || 0));
            params.set("seen_marker", state.seenMarker || "");
            params.set("timeout", String(settings.pollTimeout || 20));

            const data = await request(`messages?${params.toString()}`, {
                method: "GET",
                headers: getHeaders(),
                signal: state.pollAbortController.signal,
            });

            renderMessages(data.messages || [], false);
            state.seenMarker = data.seen_marker || state.seenMarker;
            applyReceipts(data.receipts || {});
            if ((data.messages || []).length > 0) {
                await markConversationSeen();
            }
            await loadContacts();
        } catch (error) {
            if (error.name !== "AbortError" && state.token) {
                elements.headerSubtitle.textContent = error.message;
                setTimeout(() => {
                    if (state.token) {
                        updateConversationHeader();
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

    function resizeComposer() {
        elements.messageInput.style.height = "auto";
        elements.messageInput.style.height = `${Math.min(elements.messageInput.scrollHeight, 140)}px`;
    }

    function resetComposer() {
        elements.composer.reset();
        clearReplyTarget();
        clearEditTarget();
        state.uploadProgress = 0;
        elements.filePreview.classList.add("is-hidden");
        elements.filePreview.innerHTML = "";
        elements.messageInput.style.height = "46px";
    }

    function setUploadProgress(progress) {
        state.uploadProgress = Math.max(0, Math.min(100, Math.round(progress || 0)));

        const progressNode = elements.filePreview.querySelector("[data-upload-progress]");

        if (!progressNode) {
            return;
        }

        progressNode.style.setProperty("--mychat-upload-progress", `${state.uploadProgress}%`);
        progressNode.querySelector("span").textContent = `${state.uploadProgress}%`;
    }

    function renderAttachmentPreview(file) {
        if (!file) {
            elements.filePreview.classList.add("is-hidden");
            elements.filePreview.innerHTML = "";
            return;
        }

        const isImage = file.type.startsWith("image/");
        const isVideo = file.type.startsWith("video/");
        const isAudio = file.type.startsWith("audio/");
        const previewMarkup = isImage
            ? `<img src="${URL.createObjectURL(file)}" alt="preview">`
            : `<div class="mychat-file-preview-icon">${isVideo ? "ویدیو" : isAudio ? "صدا" : "فایل"}</div>`;

        elements.filePreview.innerHTML = `
            ${previewMarkup}
            <div class="mychat-file-meta">
                <strong class="mychat-file-name">${escapeHtml(file.name)}</strong>
                <span>${escapeHtml(file.type || "file")}</span>
            </div>
            <div class="mychat-upload-progress" data-upload-progress style="--mychat-upload-progress: 0%;"><span>0%</span></div>
            <button type="button" class="mychat-icon-btn mychat-file-remove" aria-label="حذف فایل">×</button>
        `;
        elements.filePreview.classList.remove("is-hidden");
        elements.filePreview.querySelector("button").addEventListener("click", () => {
            elements.attachmentInput.value = "";
            renderAttachmentPreview(null);
        }, { once: true });
    }

    function sendMessageWithProgress(payload) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open("POST", `${settings.apiBase}send`, true);

            const headers = getHeaders();
            Object.entries(headers).forEach(([key, value]) => {
                xhr.setRequestHeader(key, value);
            });

            xhr.upload.addEventListener("progress", (event) => {
                if (!event.lengthComputable) {
                    return;
                }

                const progress = (event.loaded / event.total) * 100;
                setUploadProgress(progress);
                elements.headerSubtitle.textContent = `در حال ارسال... ${Math.round(progress)}%`;
            });

            xhr.addEventListener("load", () => {
                const data = JSON.parse(xhr.responseText || "{}");

                if (xhr.status === 401) {
                    clearSession();
                    reject(new Error(settings.strings.sessionExpired));
                    return;
                }

                if (xhr.status < 200 || xhr.status >= 300 || data.status === "error") {
                    reject(new Error(data.message || settings.strings.networkError));
                    return;
                }

                resolve(data);
            });

            xhr.addEventListener("error", () => reject(new Error(settings.strings.networkError)));
            xhr.send(payload);
        });
    }

    async function bootstrapChat() {
        setScreen("chat");
        updateConversationHeader();
        await loadContacts();
        renderContacts();
        renderEmpty();
        enterOverviewMode();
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

            syncRememberedCredentials();
            setSession({ token: data.token, userId: data.user_id, username: data.username, themePreference: data.theme_preference });
            applyTheme(data.theme_preference);
            elements.loginForm.reset();
            restoreRememberedCredentials();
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

    elements.passwordToggles.forEach((button) => {
        const input = button.parentElement?.querySelector("input");
        updatePasswordToggleButton(button, input);

        button.addEventListener("click", () => {
            const currentInput = button.parentElement?.querySelector("input");

            if (!currentInput) {
                return;
            }

            currentInput.type = currentInput.type === "password" ? "text" : "password";
            updatePasswordToggleButton(button, currentInput);
            currentInput.focus();
        });
    });

    elements.roomList.addEventListener("click", async (event) => {
        const button = event.target.closest(".mychat-room-item");

        if (!button) {
            return;
        }

        leaveOverviewMode();
        await switchConversation(button.dataset.type, Number(button.dataset.recipientId || 0));
    });

    elements.sidebarToggle.addEventListener("click", openSidebar);
    if (elements.sidebarMenu) {
        elements.sidebarMenu.addEventListener("click", () => {
            if (isMobileViewport() && elements.sidebar.classList.contains("is-open")) {
                closeSidebar();
            }
        });
    }
    elements.sidebarClose.addEventListener("click", closeSidebar);
    elements.sidebarOverlay.addEventListener("click", closeSidebar);
    elements.messages.addEventListener("scroll", () => {
        clearReceiptSelection();
        if (elements.messages.scrollTop <= 120) {
            loadOlderMessages().catch(() => {
                state.isLoadingOlderMessages = false;
                setHistoryLoaderVisible(false);
            });
        }
    });
    elements.messages.addEventListener("click", (event) => {
        const downloadTarget = event.target.closest("[data-direct-download]");

        if (downloadTarget) {
            downloadMedia(
                downloadTarget.dataset.fileUrl,
                decodeDataValue(downloadTarget.dataset.fileName)
            );
            return;
        }

        const mediaButton = event.target.closest("[data-media-open]");

        if (mediaButton) {
            clearReceiptSelection();
            openMediaViewer(
                mediaButton.dataset.mediaOpen,
                mediaButton.dataset.mediaUrl,
                decodeDataValue(mediaButton.dataset.mediaName) || getFileNameFromUrl(mediaButton.dataset.mediaUrl)
            );
            return;
        }

        const messageItem = event.target.closest(".mychat-message");

        if (!messageItem) {
            clearReceiptSelection();
        }
    });
    elements.messages.addEventListener("contextmenu", (event) => {
        const messageItem = event.target.closest(".mychat-message.is-sent");

        if (!messageItem) {
            return;
        }

        event.preventDefault();
        openMessageActionViewer(messageItem);
    });
    elements.messages.addEventListener("touchstart", handleSwipeStart, { passive: true });
    elements.messages.addEventListener("touchmove", handleSwipeMove, { passive: false });
    elements.messages.addEventListener("touchend", handleSwipeEnd, { passive: true });
    elements.messages.addEventListener("touchcancel", resetSwipeGesture, { passive: true });

    if (elements.mediaViewer) {
        elements.mediaViewer.addEventListener("click", (event) => {
            const downloadLink = event.target.closest("#mychat-media-download");

            if (downloadLink) {
                event.preventDefault();
                downloadMedia(downloadLink.dataset.fileUrl, downloadLink.dataset.fileName);
                return;
            }

            if (event.target.closest("[data-media-close]")) {
                closeMediaViewer();
            }
        });

        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && !elements.mediaViewer.classList.contains("is-hidden")) {
                closeMediaViewer();
            }
        });
    }

    if (elements.receiptViewer) {
        elements.receiptViewer.addEventListener("click", (event) => {
            if (event.target.closest("[data-receipt-close]")) {
                closeReceiptViewer();
            }
        });

        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && !elements.receiptViewer.classList.contains("is-hidden")) {
                closeReceiptViewer();
            }
        });
    }

    if (elements.messageActionsViewer) {
        elements.messageActionsViewer.addEventListener("click", (event) => {
            if (event.target.closest("[data-message-actions-close]")) {
                closeMessageActionViewer();
                return;
            }

            const actionButton = event.target.closest("[data-message-action]");

            if (!actionButton || state.messageActionTargetId <= 0) {
                return;
            }

            const messageItem = elements.messages.querySelector(`[data-id="${String(state.messageActionTargetId)}"]`);

            if (!messageItem) {
                closeMessageActionViewer();
                return;
            }

            const action = actionButton.dataset.messageAction;

            if (action === "edit") {
                setEditTarget({
                    id: state.messageActionTargetId,
                    message: messageItem.querySelector(".mychat-text")?.textContent || "",
                    summary: messageItem.dataset.summary || "پیام",
                });
                closeMessageActionViewer();
                return;
            }

            if (action === "info") {
                openReceiptViewer(state.messageActionTargetId);
            }
        });

        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && !elements.messageActionsViewer.classList.contains("is-hidden")) {
                closeMessageActionViewer();
            }
        });
    }

    if (elements.themeToggle) {
        elements.themeToggle.addEventListener("click", async () => {
            const previousTheme = state.themePreference;
            const nextTheme = state.themePreference === "dark" ? "light" : "dark";
            applyTheme(nextTheme);

            try {
                await persistThemePreference(nextTheme);
            } catch (error) {
                applyTheme(previousTheme);
            }
        });
    }

    if (elements.accountButton) {
        elements.accountButton.addEventListener("click", openAccountViewer);
    }

    if (elements.accountViewer) {
        elements.accountViewer.addEventListener("click", (event) => {
            if (event.target.closest("[data-account-close]")) {
                closeAccountViewer();
            }
        });

        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && !elements.accountViewer.classList.contains("is-hidden")) {
                closeAccountViewer();
            }
        });
    }

    if (elements.passwordForm) {
        elements.passwordForm.addEventListener("submit", async (event) => {
            event.preventDefault();

            const submitButton = elements.passwordForm.querySelector("button[type='submit']");
            const formData = new FormData(elements.passwordForm);
            const currentPassword = String(formData.get("current_password") || "").trim();
            const newPassword = String(formData.get("new_password") || "").trim();
            const confirmPassword = String(formData.get("confirm_password") || "").trim();

            if (elements.passwordStatus) {
                elements.passwordStatus.textContent = "";
            }

            if (newPassword !== confirmPassword) {
                if (elements.passwordStatus) {
                    elements.passwordStatus.textContent = settings.strings.changePasswordMismatch || "تکرار رمز عبور با رمز جدید یکسان نیست.";
                }
                return;
            }

            if (newPassword.length < 6) {
                if (elements.passwordStatus) {
                    elements.passwordStatus.textContent = settings.strings.changePasswordTooShort || "رمز عبور جدید باید حداقل 6 کاراکتر باشد.";
                }
                return;
            }

            if (!window.confirm(settings.strings.changePasswordConfirm || "با تغییر رمز از همه دستگاه‌ها خارج می‌شوید. ادامه می‌دهید؟")) {
                return;
            }

            submitButton.disabled = true;

            try {
                const data = await request("account/password", {
                    method: "POST",
                    headers: { ...getHeaders({ "Content-Type": "application/json" }) },
                    body: JSON.stringify({
                        user_id: state.userId,
                        current_password: currentPassword,
                        new_password: newPassword,
                        confirm_password: confirmPassword,
                    }),
                });

                if (localStorage.getItem(storageKeys.rememberCredentials) === "1") {
                    localStorage.setItem(storageKeys.rememberedPassword, newPassword);
                }

                if (elements.passwordStatus) {
                    elements.passwordStatus.textContent = data.message || settings.strings.changePasswordLoggedOut || settings.strings.changePasswordSuccess || "رمز عبور تغییر کرد و از همه دستگاه‌ها خارج شدید. دوباره وارد شوید.";
                }

                window.setTimeout(() => {
                    forceRelogin(data.message || settings.strings.changePasswordLoggedOut || settings.strings.changePasswordSuccess || "رمز عبور تغییر کرد و از همه دستگاه‌ها خارج شدید. دوباره وارد شوید.");
                }, 900);
            } catch (error) {
                if (elements.passwordStatus) {
                    elements.passwordStatus.textContent = error.message || settings.strings.networkError;
                }
            } finally {
                submitButton.disabled = false;
            }
        });
    }

    if (elements.adminGenerateCreatePassword && elements.adminCreateForm) {
        elements.adminGenerateCreatePassword.addEventListener("click", () => {
            const password = generateSecurePassword();
            const passwordInput = elements.adminCreateForm.elements.password;

            if (passwordInput) {
                passwordInput.value = password;
                passwordInput.focus();
                passwordInput.select();
            }

            setCreatePasswordOutput(password);
            setStatusMessage(elements.adminCreateStatus, "رمز تصادفی جدید ساخته شد.", "success");
        });
    }

    if (elements.adminCopyCreatePassword && elements.adminCreateForm) {
        elements.adminCopyCreatePassword.addEventListener("click", async () => {
            const passwordInput = elements.adminCreateForm.elements.password;
            const password = String(passwordInput?.value || elements.adminCreatePasswordValue?.textContent || "").trim();

            if (!password) {
                setStatusMessage(elements.adminCreateStatus, "ابتدا یک رمز بساز یا وارد کن.");
                return;
            }

            try {
                await copyTextToClipboard(password);
                setStatusMessage(elements.adminCreateStatus, "رمز در کلیپ‌بورد کپی شد.", "success");
            } catch (error) {
                setStatusMessage(elements.adminCreateStatus, "کپی رمز انجام نشد.");
            }
        });
    }

    if (elements.adminCreateForm) {
        elements.adminCreateForm.addEventListener("submit", async (event) => {
            event.preventDefault();

            const submitButton = elements.adminCreateForm.querySelector('button[type="submit"]');
            const formData = new FormData(elements.adminCreateForm);
            const username = String(formData.get("username") || "").trim();
            const password = String(formData.get("password") || "").trim();

            submitButton.disabled = true;
            setStatusMessage(elements.adminCreateStatus, "در حال ساخت کاربر...");

            try {
                const data = await request("admin/users", {
                    method: "POST",
                    headers: { ...getHeaders({ "Content-Type": "application/json" }) },
                    body: JSON.stringify({
                        user_id: state.userId,
                        username,
                        password,
                    }),
                });

                elements.adminCreateForm.reset();
                setCreatePasswordOutput(data.generated_password || "");
                setStatusMessage(elements.adminCreateStatus, data.message || "کاربر جدید ساخته شد.", "success");
                state.admin.userPage = 1;
                state.admin.logPage = 1;
                await refreshAdminData(1, 1);
                await loadContacts();
            } catch (error) {
                setStatusMessage(elements.adminCreateStatus, error.message || settings.strings.networkError);
            } finally {
                submitButton.disabled = false;
            }
        });
    }

    if (elements.adminSearchForm) {
        elements.adminSearchForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            state.admin.search = String(elements.adminSearchInput?.value || "").trim();
            state.admin.userPage = 1;
            await loadAdminUsers(1);
        });
    }

    if (elements.adminClearSearch) {
        elements.adminClearSearch.addEventListener("click", async () => {
            state.admin.search = "";
            if (elements.adminSearchInput) {
                elements.adminSearchInput.value = "";
            }
            await loadAdminUsers(1);
        });
    }

    if (elements.adminUsersPagination) {
        elements.adminUsersPagination.addEventListener("click", async (event) => {
            const button = event.target.closest("[data-admin-users-page]");

            if (!button) {
                return;
            }

            await loadAdminUsers(Number(button.dataset.adminUsersPage || 1));
        });
    }

    if (elements.adminLogsPagination) {
        elements.adminLogsPagination.addEventListener("click", async (event) => {
            const button = event.target.closest("[data-admin-logs-page]");

            if (!button) {
                return;
            }

            await loadAdminLogs(Number(button.dataset.adminLogsPage || 1));
        });
    }

    if (elements.adminUserList) {
        elements.adminUserList.addEventListener("click", async (event) => {
            const generateButton = event.target.closest("[data-admin-generate-password]");

            if (generateButton) {
                const form = generateButton.closest("form");
                const input = form?.querySelector('input[name="password"]');

                if (!input) {
                    return;
                }

                input.value = generateSecurePassword();
                input.focus();
                input.select();
                setStatusMessage(elements.adminUsersStatus, "رمز تصادفی جدید برای کاربر ساخته شد.", "success");
                return;
            }

            const copyButton = event.target.closest("[data-admin-copy-password]");

            if (copyButton) {
                const form = copyButton.closest("form");
                const input = form?.querySelector('input[name="password"]');
                const password = String(input?.value || "").trim();

                if (!password) {
                    setStatusMessage(elements.adminUsersStatus, "ابتدا رمز را تولید یا وارد کن.");
                    return;
                }

                try {
                    await copyTextToClipboard(password);
                    setStatusMessage(elements.adminUsersStatus, "رمز در کلیپ‌بورد کپی شد.", "success");
                } catch (error) {
                    setStatusMessage(elements.adminUsersStatus, "کپی رمز انجام نشد.");
                }
                return;
            }

            const deleteButton = event.target.closest("[data-admin-delete-user]");

            if (deleteButton) {
                const targetUserId = Number(deleteButton.dataset.adminDeleteUser || 0);
                const targetUsername = deleteButton.dataset.adminDeleteUsername || "این کاربر";

                if (!window.confirm(`کاربر ${targetUsername} حذف شود؟ تمام پیام‌ها و داده‌های وابسته هم حذف می‌شوند.`)) {
                    return;
                }

                deleteButton.disabled = true;
                setStatusMessage(elements.adminUsersStatus, "در حال حذف کاربر...");

                try {
                    const data = await request("admin/users/delete", {
                        method: "POST",
                        headers: { ...getHeaders({ "Content-Type": "application/json" }) },
                        body: JSON.stringify({
                            user_id: state.userId,
                            target_user_id: targetUserId,
                        }),
                    });

                    setStatusMessage(elements.adminUsersStatus, data.message || "کاربر حذف شد.", "success");
                    await refreshAdminData(state.admin.userPage, 1);
                    await loadContacts();
                } catch (error) {
                    setStatusMessage(elements.adminUsersStatus, error.message || settings.strings.networkError);
                } finally {
                    deleteButton.disabled = false;
                }
            }
        });

        elements.adminUserList.addEventListener("submit", async (event) => {
            const updateForm = event.target.closest("[data-admin-update-form]");
            const resetForm = event.target.closest("[data-admin-reset-form]");

            if (!updateForm && !resetForm) {
                return;
            }

            event.preventDefault();

            if (updateForm) {
                const submitButton = updateForm.querySelector('button[type="submit"]');
                const usernameInput = updateForm.querySelector('input[name="username"]');
                const targetUserId = Number(updateForm.dataset.userId || 0);
                submitButton.disabled = true;
                setStatusMessage(elements.adminUsersStatus, "در حال ذخیره نام کاربری...");

                try {
                    const data = await request("admin/users/update", {
                        method: "POST",
                        headers: { ...getHeaders({ "Content-Type": "application/json" }) },
                        body: JSON.stringify({
                            user_id: state.userId,
                            target_user_id: targetUserId,
                            username: String(usernameInput?.value || "").trim(),
                        }),
                    });

                    setStatusMessage(elements.adminUsersStatus, data.message || "نام کاربری ذخیره شد.", "success");
                    await refreshAdminData(state.admin.userPage, 1);
                    await loadContacts();
                } catch (error) {
                    setStatusMessage(elements.adminUsersStatus, error.message || settings.strings.networkError);
                } finally {
                    submitButton.disabled = false;
                }

                return;
            }

            if (resetForm) {
                const submitButton = resetForm.querySelector('button[type="submit"]');
                const passwordInput = resetForm.querySelector('input[name="password"]');
                const targetUserId = Number(resetForm.dataset.userId || 0);
                submitButton.disabled = true;
                setStatusMessage(elements.adminUsersStatus, "در حال ریست رمز عبور...");

                try {
                    const data = await request("admin/users/reset-password", {
                        method: "POST",
                        headers: { ...getHeaders({ "Content-Type": "application/json" }) },
                        body: JSON.stringify({
                            user_id: state.userId,
                            target_user_id: targetUserId,
                            password: String(passwordInput?.value || "").trim(),
                        }),
                    });

                    if (passwordInput) {
                        passwordInput.value = data.generated_password || "";
                        passwordInput.focus();
                        passwordInput.select();
                    }

                    setStatusMessage(elements.adminUsersStatus, `${data.message || "رمز کاربر ریست شد."} رمز جدید آماده کپی است.`, "success");
                    await refreshAdminData(state.admin.userPage, 1);
                } catch (error) {
                    setStatusMessage(elements.adminUsersStatus, error.message || settings.strings.networkError);
                } finally {
                    submitButton.disabled = false;
                }
            }
        });
    }

    elements.composer.addEventListener("submit", async (event) => {
        event.preventDefault();

        const submitButton = elements.composer.querySelector("button[type='submit']");
        const message = elements.messageInput.value.trim();
        const attachment = elements.attachmentInput.files[0];
        const isEditing = isEditingMessage();

        if (!isEditing && !message && !attachment) {
            elements.headerSubtitle.textContent = settings.strings.emptyMessage;
            return;
        }

        if (isEditing) {
            submitButton.disabled = true;
            elements.headerSubtitle.textContent = "در حال ویرایش...";

            try {
                const data = await request("messages/update", {
                    method: "POST",
                    headers: { ...getHeaders({ "Content-Type": "application/json" }) },
                    body: JSON.stringify({
                        user_id: state.userId,
                        room_type: state.activeConversation.type,
                        recipient_id: state.activeConversation.recipientId,
                        message_id: state.editTarget.id,
                        message,
                    }),
                });

                updateRenderedMessageContent(state.editTarget.id, data.text ?? message, data.edited_at || "");
                clearEditTarget();
                elements.messageInput.value = "";
                resizeComposer();
                updateConversationHeader();
            } catch (error) {
                elements.headerSubtitle.textContent = error.message || settings.strings.networkError;
            } finally {
                submitButton.disabled = false;
            }

            return;
        }

        const payload = new FormData();
        payload.append("user_id", String(state.userId));
        payload.append("room_type", state.activeConversation.type);
        payload.append("message", message);

        if (state.activeConversation.type === "direct") {
            payload.append("recipient_id", String(state.activeConversation.recipientId));
        }

        if (state.replyTarget && state.replyTarget.id) {
            payload.append("reply_to_id", String(state.replyTarget.id));
        }

        if (attachment) {
            payload.append("attachment", attachment);
        }

        submitButton.disabled = true;
        setUploadProgress(0);
        elements.headerSubtitle.textContent = settings.strings.sending;

        try {
            stopPolling();

            await sendMessageWithProgress(payload);

            resetComposer();
            await loadLatestMessages();
            await markConversationSeen();
            await loadContacts();
            updateConversationHeader();
            pollMessages();
        } catch (error) {
            elements.headerSubtitle.textContent = error.message;
            pollMessages();
        } finally {
            submitButton.disabled = false;
        }
    });

    elements.messages.addEventListener("error", (event) => {
        const mediaNode = event.target.closest(".mychat-media");

        if (!mediaNode || !mediaNode.dataset.fileUrl) {
            return;
        }

        mediaNode.outerHTML = createFallbackFileCard(
            mediaNode.dataset.fileUrl,
            decodeDataValue(mediaNode.dataset.fileName),
            mediaNode.dataset.fileType || "file"
        );
    }, true);

    elements.messageInput.addEventListener("input", resizeComposer);
    elements.messageInput.addEventListener("keydown", (event) => {
        if (!canUseEnterToSend() && event.key === "Enter") {
            event.stopPropagation();
            return;
        }

        if (canUseEnterToSend() && !event.isComposing && event.key === "Enter" && !event.shiftKey) {
            event.preventDefault();
            elements.composer.requestSubmit();
        }
    });
    if (elements.rememberCredentials) {
        elements.rememberCredentials.addEventListener("change", syncRememberedCredentials);
    }

    if (elements.roomSearch) {
        elements.roomSearch.addEventListener("input", (event) => {
            state.roomSearchQuery = String(event.target.value || "");
            renderContacts();
        });
    }

    elements.attachmentInput.addEventListener("change", (event) => {
        renderAttachmentPreview(event.target.files[0] || null);
    });

    restoreRememberedCredentials();
    applyTheme(state.themePreference);
    resizeComposer();
    renderContacts();
    renderAdminPanelVisibility();

    if (state.token && state.userId) {
        bootstrapChat().catch(() => {
            clearSession();
        });
    } else {
        renderEmpty();
        setScreen("login");
    }
})();