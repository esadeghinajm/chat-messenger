<?php if (!defined('ABSPATH')) exit; ?>

<div class="mychat-app" id="mychat-app" dir="rtl">
    <!-- Login screen shown before a valid session is established. -->
    <section class="mychat-screen mychat-screen-login" data-screen="login">
        <div class="mychat-auth-card">
            <div class="mychat-brand">
                <span class="mychat-brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 4L10 15"></path>
                        <path d="M21 4L14 20L10 15L4 11L21 4Z"></path>
                    </svg>
                </span>
                <div>
                    <h2>ورود به بوگو</h2>
                </div>
            </div>

            <form id="mychat-login-form" class="mychat-form" novalidate>
                <label class="mychat-field">
                    <span>نام کاربری</span>
                    <input type="text" name="username" autocomplete="username" required>
                </label>
                <label class="mychat-field">
                    <span>رمز عبور</span>
                    <span class="mychat-password-input-wrap">
                        <input type="password" name="password" autocomplete="current-password" required>
                        <button type="button" class="mychat-password-toggle" data-password-toggle aria-label="نمایش رمز عبور">👁</button>
                    </span>
                </label>
                <label class="mychat-check">
                    <input type="checkbox" name="remember_credentials" id="mychat-remember-credentials">
                    <span>نام کاربری و رمز عبور ذخیره شود</span>
                </label>
                <button type="submit" class="mychat-primary-btn">ورود</button>
                <p class="mychat-status" id="mychat-login-status" aria-live="polite"></p>
            </form>
        </div>
    </section>

    <!-- Main chat shell shown after login. -->
    <section class="mychat-screen mychat-screen-chat is-hidden" data-screen="chat">
        <div class="mychat-shell">
            <!-- Conversation list for the global room and private chats. -->
            <aside class="mychat-sidebar" id="mychat-sidebar">
                <div class="mychat-sidebar-head">
                    <div>
                        <strong>گفتگوها</strong>
                    </div>
                    <button type="button" class="mychat-icon-btn mychat-sidebar-close" id="mychat-sidebar-close" aria-label="بستن فهرست گفتگوها">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 6L6 18"></path>
                            <path d="M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
                <div class="mychat-room-list" id="mychat-room-list"></div>
            </aside>

            <button type="button" class="mychat-sidebar-overlay" id="mychat-sidebar-overlay" aria-label="بستن منوی گفتگوها"></button>

            <div class="mychat-main">
                <!-- Sticky chat header with room info and quick actions. -->
                <header class="mychat-header">
                    <div class="mychat-header-side">
                        <button type="button" class="mychat-icon-btn" id="mychat-sidebar-toggle" aria-label="نمایش گفتگوها">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                                <path d="M4 7h16"></path>
                                <path d="M4 12h16"></path>
                                <path d="M4 17h16"></path>
                            </svg>
                        </button>

                        <div class="mychat-header-meta">
                            <div class="mychat-avatar" id="mychat-avatar-letter">G</div>
                            <div>
                                <strong id="mychat-header-title">دورهمی</strong>
                                <span id="mychat-header-subtitle">اتصال برقرار است</span>
                            </div>
                        </div>
                    </div>

                    <div class="mychat-header-actions">
                        <button type="button" class="mychat-icon-btn" id="mychat-account-btn" aria-label="تنظیمات حساب">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="8" r="4"></circle>
                                <path d="M5 20a7 7 0 0 1 14 0"></path>
                            </svg>
                        </button>

                        <button type="button" class="mychat-icon-btn" id="mychat-theme-toggle" aria-label="تغییر تم">
                            <svg class="mychat-theme-icon mychat-theme-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="4"></circle>
                                <path d="M12 2v2"></path>
                                <path d="M12 20v2"></path>
                                <path d="m4.93 4.93 1.41 1.41"></path>
                                <path d="m17.66 17.66 1.41 1.41"></path>
                                <path d="M2 12h2"></path>
                                <path d="M20 12h2"></path>
                                <path d="m6.34 17.66-1.41 1.41"></path>
                                <path d="m19.07 4.93-1.41 1.41"></path>
                            </svg>
                            <svg class="mychat-theme-icon mychat-theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 12.79A9 9 0 1 1 11.21 3c0 3.03 1.2 5.93 3.34 8.07A11.4 11.4 0 0 0 21 12.79Z"></path>
                            </svg>
                        </button>

                        <button type="button" class="mychat-icon-btn" id="mychat-logout-btn" aria-label="خروج">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M15 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h9"></path>
                                <path d="M10 12h10"></path>
                                <path d="M17 7l5 5-5 5"></path>
                            </svg>
                        </button>
                    </div>
                </header>

                <!-- Incrementally rendered messages are injected here by main.js. -->
                <div class="mychat-messages" id="mychat-messages" aria-live="polite">
                    <div class="mychat-history-loader is-hidden" id="mychat-history-loader">در حال بارگذاری پیام‌های قبلی...</div>
                </div>

                <!-- Composer supports replying, attachments, and plain text messages. -->
                <form id="mychat-composer" class="mychat-composer" enctype="multipart/form-data">
                    <button type="submit" class="mychat-send-btn" aria-label="ارسال">
                        <svg viewBox="0 0 24 24" fill="currentColor">
                            <path d="M21.7 2.29a1 1 0 0 0-1.05-.16L2.65 9.13a1 1 0 0 0 .09 1.87l7.11 2.37 2.38 7.11a1 1 0 0 0 .93.68h.05a1 1 0 0 0 .91-.78l7.75-17.01a1 1 0 0 0-.17-1.08Z"></path>
                        </svg>
                    </button>

                    <div class="mychat-input-wrap">
                        <!-- Active reply target preview; hidden until a message is selected for reply. -->
                        <div id="mychat-reply-preview" class="mychat-reply-preview is-hidden"></div>
                        <!-- Active edit target preview; hidden until one of your messages enters edit mode. -->
                        <div id="mychat-edit-preview" class="mychat-reply-preview mychat-edit-preview is-hidden"></div>
                        <!-- Selected attachment preview; hidden until a file is chosen. -->
                        <div id="mychat-file-preview" class="mychat-file-preview is-hidden"></div>
                        <textarea id="mychat-message-input" name="message" rows="1" placeholder="پیام خود رو بنویسید" enterkeyhint="enter"></textarea>
                    </div>

                    <label class="mychat-icon-btn mychat-file-btn" for="mychat-attachment" aria-label="ضمیمه فایل">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21.4 11.1l-8.49 8.49a5 5 0 0 1-7.07-7.07l9.19-9.2a3.5 3.5 0 0 1 4.95 4.95l-9.2 9.19a2 2 0 1 1-2.82-2.82l8.48-8.49"></path>
                        </svg>
                    </label>
                    <input id="mychat-attachment" name="attachment" type="file" accept="image/*,video/*,audio/*,.pdf,.txt,.csv,.json,.zip,.rar,.7z,.doc,.docx,.xls,.xlsx,.ppt,.pptx">
                </form>
            </div>
        </div>
    </section>

    <div class="mychat-media-viewer is-hidden" id="mychat-media-viewer" aria-hidden="true">
        <button type="button" class="mychat-media-viewer-backdrop" data-media-close aria-label="بستن پیش‌نمایش"></button>
        <div class="mychat-media-viewer-dialog" role="dialog" aria-modal="true" aria-label="نمایش رسانه">
            <div class="mychat-media-viewer-head">
                <strong id="mychat-media-viewer-title">رسانه</strong>
                <div class="mychat-media-viewer-actions">
                    <a id="mychat-media-download" class="mychat-media-action" href="#" download>ذخیره</a>
                    <button type="button" class="mychat-icon-btn" data-media-close aria-label="بستن">×</button>
                </div>
            </div>
            <div class="mychat-media-viewer-body" id="mychat-media-viewer-body"></div>
        </div>
    </div>

    <div class="mychat-receipt-viewer is-hidden" id="mychat-receipt-viewer" aria-hidden="true">
        <button type="button" class="mychat-media-viewer-backdrop" data-receipt-close aria-label="بستن جزئیات سین"></button>
        <div class="mychat-receipt-viewer-dialog" role="dialog" aria-modal="true" aria-label="جزئیات سین پیام">
            <div class="mychat-media-viewer-head">
                <strong id="mychat-receipt-viewer-title">جزئیات سین</strong>
                <div class="mychat-media-viewer-actions">
                    <button type="button" class="mychat-icon-btn" data-receipt-close aria-label="بستن">×</button>
                </div>
            </div>
            <div class="mychat-receipt-viewer-body" id="mychat-receipt-viewer-body"></div>
        </div>
    </div>

    <div class="mychat-message-actions-viewer is-hidden" id="mychat-message-actions-viewer" aria-hidden="true">
        <button type="button" class="mychat-media-viewer-backdrop" data-message-actions-close aria-label="بستن عملیات پیام"></button>
        <div class="mychat-message-actions-dialog" role="dialog" aria-modal="true" aria-label="عملیات پیام">
            <div class="mychat-message-actions-sheet">
                <div class="mychat-message-actions-head">
                    <strong id="mychat-message-actions-title">عملیات پیام</strong>
                    <span id="mychat-message-actions-subtitle">انتخاب کن با این پیام چه کاری انجام شود.</span>
                </div>
                <div class="mychat-message-actions-list" id="mychat-message-actions-list"></div>
            </div>
        </div>
    </div>

    <div class="mychat-account-viewer is-hidden" id="mychat-account-viewer" aria-hidden="true">
        <button type="button" class="mychat-media-viewer-backdrop" data-account-close aria-label="بستن تنظیمات حساب"></button>
        <div class="mychat-account-viewer-dialog" role="dialog" aria-modal="true" aria-label="تنظیمات حساب">
            <div class="mychat-media-viewer-head">
                <strong>تنظیمات حساب</strong>
                <div class="mychat-media-viewer-actions">
                    <button type="button" class="mychat-icon-btn" data-account-close aria-label="بستن">×</button>
                </div>
            </div>
            <div class="mychat-account-viewer-body">
                <div class="mychat-account-card">
                    <strong id="mychat-account-username">کاربر</strong>
                    <span>برای حفظ امنیت، رمز جدید را فقط برای خودت نگه دار.</span>
                </div>

                <form id="mychat-password-form" class="mychat-form mychat-password-form" novalidate>
                    <label class="mychat-field">
                        <span>رمز عبور فعلی</span>
                        <span class="mychat-password-input-wrap">
                            <input type="password" name="current_password" autocomplete="current-password" required>
                            <button type="button" class="mychat-password-toggle" data-password-toggle aria-label="نمایش رمز عبور">👁</button>
                        </span>
                    </label>
                    <label class="mychat-field">
                        <span>رمز عبور جدید</span>
                        <span class="mychat-password-input-wrap">
                            <input type="password" name="new_password" autocomplete="new-password" required>
                            <button type="button" class="mychat-password-toggle" data-password-toggle aria-label="نمایش رمز عبور">👁</button>
                        </span>
                    </label>
                    <label class="mychat-field">
                        <span>تکرار رمز عبور جدید</span>
                        <span class="mychat-password-input-wrap">
                            <input type="password" name="confirm_password" autocomplete="new-password" required>
                            <button type="button" class="mychat-password-toggle" data-password-toggle aria-label="نمایش رمز عبور">👁</button>
                        </span>
                    </label>
                    <button type="submit" class="mychat-primary-btn">ذخیره رمز جدید</button>
                    <p class="mychat-status mychat-account-status" id="mychat-password-status" aria-live="polite"></p>
                </form>

                <section class="mychat-admin-panel is-hidden" id="mychat-admin-panel" aria-label="پنل ادمین داخلی">
                    <div class="mychat-admin-hero">
                        <div class="mychat-admin-hero-copy">
                            <p class="mychat-admin-kicker">داشبورد مدیریت</p>
                            <strong>پنل ادمین داخلی</strong>
                            <span>ساخت کاربر، ریست رمز، جستجو در اعضا و بررسی گزارش‌ها بدون خروج از فضای گفتگو.</span>
                        </div>
                        <div class="mychat-admin-hero-side">
                            <span class="mychat-admin-chip">فقط برای ebrahim و nazanin</span>
                            <div class="mychat-admin-note-list">
                                <span>کاربران</span>
                                <span>رمزها</span>
                                <span>گزارش‌ها</span>
                            </div>
                        </div>
                    </div>

                    <div class="mychat-admin-grid">
                        <form id="mychat-admin-create-form" class="mychat-form mychat-admin-card mychat-admin-create-card" novalidate>
                            <div class="mychat-admin-card-head">
                                <div>
                                    <strong>ساخت کاربر جدید</strong>
                                    <span>نام کاربری و رمز اولیه را سریع بساز و تحویل بده.</span>
                                </div>
                                <span class="mychat-admin-chip">ایجاد فوری</span>
                            </div>
                            <div class="mychat-admin-form-grid">
                                <label class="mychat-field">
                                    <span>نام کاربری جدید</span>
                                    <input type="text" name="username" autocomplete="off" required>
                                </label>
                                <label class="mychat-field">
                                    <span>رمز اولیه</span>
                                    <input type="text" name="password" autocomplete="off" placeholder="اگر خالی بماند خودکار ساخته می‌شود">
                                </label>
                            </div>
                            <div class="mychat-admin-inline-actions tight">
                                <button type="button" class="mychat-secondary-btn" id="mychat-admin-generate-create-password">تولید رمز تصادفی</button>
                                <button type="button" class="mychat-secondary-btn" id="mychat-admin-copy-create-password">کپی رمز</button>
                            </div>
                            <button type="submit" class="mychat-primary-btn">ساخت کاربر</button>
                            <p class="mychat-status mychat-account-status" id="mychat-admin-create-status" aria-live="polite"></p>
                            <div class="mychat-admin-password-output is-hidden" id="mychat-admin-create-password-output">
                                <strong>رمز آماده تحویل</strong>
                                <span id="mychat-admin-create-password-value"></span>
                            </div>
                        </form>

                        <div class="mychat-admin-card mychat-admin-users-card">
                            <div class="mychat-admin-card-head">
                                <div>
                                    <strong>فهرست کاربران</strong>
                                    <span>جستجو، صفحه‌بندی، ویرایش نام کاربری و مدیریت دسترسی‌ها.</span>
                                </div>
                                <span class="mychat-admin-chip">مدیریت کاربران</span>
                            </div>
                            <form id="mychat-admin-search-form" class="mychat-form mychat-admin-search-form mychat-admin-toolbar" novalidate>
                                <label class="mychat-field">
                                    <span>جستجو در کاربران</span>
                                    <input type="search" id="mychat-admin-search-input" name="search" placeholder="مثلا ali یا sara">
                                </label>
                                <div class="mychat-admin-inline-actions tight">
                                    <button type="submit" class="mychat-secondary-btn">جستجو</button>
                                    <button type="button" class="mychat-secondary-btn" id="mychat-admin-clear-search">پاک‌کردن</button>
                                </div>
                            </form>
                            <p class="mychat-status mychat-account-status" id="mychat-admin-users-status" aria-live="polite"></p>
                            <div class="mychat-admin-user-list" id="mychat-admin-user-list"></div>
                            <div class="mychat-admin-pagination" id="mychat-admin-users-pagination"></div>
                        </div>

                        <div class="mychat-admin-card mychat-admin-logs-card">
                            <div class="mychat-admin-card-head">
                                <div>
                                    <strong>گزارش اقدامات</strong>
                                    <span>ثبت عملیات ساخت، ویرایش، ریست رمز و حذف کاربران برای پیگیری دقیق.</span>
                                </div>
                                <span class="mychat-admin-chip">ردیابی تغییرات</span>
                            </div>
                            <p class="mychat-status mychat-account-status" id="mychat-admin-logs-status" aria-live="polite"></p>
                            <div class="mychat-admin-log-list" id="mychat-admin-log-list"></div>
                            <div class="mychat-admin-pagination" id="mychat-admin-logs-pagination"></div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>