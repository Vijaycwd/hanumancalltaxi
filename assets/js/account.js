(function () {
    "use strict";

    var state = { csrfToken: "", user: null };
    var message = document.getElementById("accountMessage");

    function setMessage(text, success) {
        if (!message) return;
        message.textContent = text || "";
        message.classList.toggle("is-success", Boolean(success));
    }

    function decodeResponse(response) {
        return response.json().then(function (body) {
            if (!response.ok) {
                var error = new Error(body.error || "The request could not be completed.");
                error.status = response.status;
                error.retryAfter = body.retryAfter || 0;
                throw error;
            }
            return body;
        });
    }

    function request(url, options) {
        options = options || {};
        var headers = options.headers || {};
        if (options.method === "POST") {
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = state.csrfToken;
        }
        options.headers = headers;
        options.credentials = "same-origin";
        return fetch(url, options).then(decodeResponse);
    }

    function setHeaderAccount() {
        var loginLink = document.getElementById("hctLoginLink");
        var profileLink = document.getElementById("hctProfileLink");
        var accountMenu = document.getElementById("hctAccountMenu");
        var accountName = document.getElementById("hctAccountName");
        var adminLink = document.getElementById("hctAdminLink");
        if (loginLink) loginLink.hidden = Boolean(state.user);
        if (profileLink) {
            profileLink.hidden = !state.user;
            if (state.user) profileLink.textContent = "Hi, " + state.user.name.split(/\s+/)[0];
        }
        if (accountMenu) accountMenu.hidden = !state.user;
        if (state.user && accountName) accountName.textContent = state.user.name.split(/\s+/)[0];
        if (adminLink) adminLink.hidden = !(state.user && state.user.isAdmin);
    }

    function openAuthDialog() {
        var dialog = document.getElementById("hctAuthDialog");
        if (!dialog) {
            redirectToLogin("index.html#booking");
            return;
        }
        state.ready.then(function () {
            if (dialog.open || state.user) return;
            dialog.showModal();
            var name = document.getElementById("registrationName");
            if (name) name.focus();
        });
    }

    function redirectToLogin(returnTo) {
        location.href = "login.php?return=" + encodeURIComponent(returnTo || "profile.php");
    }

    function safeReturnPath() {
        var candidate = new URLSearchParams(location.search).get("return") || "profile.php";
        try {
            var parsed = new URL(candidate, location.href);
            if (parsed.origin !== location.origin) return "profile.php";
            if (!/^(index\.html|profile\.php|admin\.php)$/.test(parsed.pathname.split("/").pop())) return "profile.php";
            return parsed.pathname.split("/").pop() + parsed.search + parsed.hash;
        } catch (error) {
            return "profile.php";
        }
    }

    function initializeLogin() {
        var mobileForm = document.getElementById("mobileForm");
        if (!mobileForm) return;
        if (state.user && !document.getElementById("hctAuthDialog")) {
            location.href = safeReturnPath();
            return;
        }

        var countryCode = document.getElementById("countryCode");
        var phoneNumber = document.getElementById("phoneNumber");
        var registrationName = document.getElementById("registrationName");
        var accountPassword = document.getElementById("accountPassword");
        var accountModeToggle = document.getElementById("accountModeToggle");
        var accountIntro = document.getElementById("accountIntro");
        var registrationNameLabel = document.getElementById("registrationNameLabel");
        var accountPasswordLabel = document.getElementById("accountPasswordLabel");
        var pendingMobile = "";
        var loginMode = false;
        if (accountModeToggle) accountModeToggle.addEventListener("click", function () {
            loginMode = !loginMode;
            registrationName.hidden = loginMode;
            registrationName.required = !loginMode;
            registrationNameLabel.hidden = loginMode;
            accountIntro.textContent = loginMode
                ? "Sign in to keep your session active and save bookings to your account."
                : "Create an account to save bookings, view your booking history, and keep a signed-in session while you use the site.";
            accountPassword.autocomplete = loginMode ? "current-password" : "new-password";
            accountPasswordLabel.innerHTML = loginMode ? "Password" : "Password <span>(at least 8 characters)</span>";
            document.getElementById("loginTitle").textContent = loginMode ? "Sign in to your account" : "Create your account";
            buttonText(loginMode ? "Sign in" : "Create account");
            accountModeToggle.textContent = loginMode ? "New here? Create an account" : "Already have an account? Sign in";
            setMessage("");
        });

        function buttonText(text) {
            var button = document.getElementById("continueAccountButton");
            if (button) button.textContent = text;
        }

        mobileForm.addEventListener("submit", function (event) {
            event.preventDefault();
            if (!loginMode && (!registrationName || registrationName.value.trim().length < 2)) {
                setMessage("Enter your name to continue.");
                if (registrationName) registrationName.focus();
                return;
            }
            var digits = phoneNumber.value.replace(/\D/g, "");
            pendingMobile = countryCode.value + digits;
            if (!/^\+[1-9][0-9]{6,14}$/.test(pendingMobile)) {
                setMessage("Enter a valid mobile number with its country code.");
                return;
            }
            if (!accountPassword || accountPassword.value.length < 8 || accountPassword.value.length > 72) {
                setMessage("Choose a password between 8 and 72 characters.");
                if (accountPassword) accountPassword.focus();
                return;
            }
            var button = document.getElementById("continueAccountButton");
            button.disabled = true;
            setMessage("");
            window.HCT_AUTH_READY.then(function () {
                return request("account-api.php?action=" + (loginMode ? "login" : "register"), {
                    method: "POST",
                    body: JSON.stringify({
                        name: registrationName.value.trim(),
                        mobile: pendingMobile,
                        password: accountPassword.value,
                        email: ""
                    })
                });
            }).then(function (result) {
                state.user = result.user;
                state.csrfToken = result.csrfToken;
                setHeaderAccount();
                var authDialog = document.getElementById("hctAuthDialog");
                if (authDialog && authDialog.open) {
                    authDialog.close();
                    if (typeof window.HCT_AUTH_AFTER_LOGIN === "function") {
                        var afterLogin = window.HCT_AUTH_AFTER_LOGIN;
                        window.HCT_AUTH_AFTER_LOGIN = null;
                        afterLogin();
                    }
                    return;
                }
                location.href = safeReturnPath();
            }).catch(function (error) {
                setMessage(error.message);
            }).finally(function () {
                button.disabled = false;
            });
        });

        var closeButton = document.getElementById("hctAuthClose");
        var authDialog = document.getElementById("hctAuthDialog");
        if (closeButton && authDialog) {
            closeButton.addEventListener("click", function () {
                window.HCT_AUTH_AFTER_LOGIN = null;
                authDialog.close();
            });
            authDialog.addEventListener("click", function (event) {
                if (event.target === authDialog) {
                    window.HCT_AUTH_AFTER_LOGIN = null;
                    authDialog.close();
                }
            });
        }
    }

    function createElement(tag, className, text) {
        var element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined) element.textContent = text;
        return element;
    }

    function displayDate(value) {
        if (!value) return "Not set";
        var date = new Date(String(value).replace(" ", "T") + "Z");
        return isNaN(date.getTime()) ? value : date.toLocaleString();
    }

    function appendBookingDetails(card, booking) {
        card.appendChild(createElement("p", "", "Pickup: " + booking.pickup));
        card.appendChild(createElement("p", "", "Drop: " + booking.destination));
        card.appendChild(createElement("p", "", "Departure: " + displayDate(booking.departure_at)));
        card.appendChild(createElement("p", "", "Vehicle: " + (booking.vehicle_name || "To be assigned") + " · " + booking.passengers + " passenger(s)"));
        card.appendChild(createElement("p", "", "Fare: " + (booking.fare_pending || booking.fare === null ? "To be confirmed" : "₹" + booking.fare)));
        if (booking.route_distance_km) card.appendChild(createElement("p", "", "Route: " + booking.route_distance_km + " km"));
        if (booking.driver_name || booking.driver_mobile || booking.driver_vehicle) {
            var driver = createElement("p", "hct-booking-driver", "Driver: " + (booking.driver_name || "Assigned"));
            driver.textContent += booking.driver_mobile ? " · " + booking.driver_mobile : "";
            driver.textContent += booking.driver_vehicle ? " · " + booking.driver_vehicle : "";
            card.appendChild(driver);
        } else if (booking.status === "confirmed" || booking.status === "in_progress") {
            card.appendChild(createElement("p", "hct-booking-driver", "Driver details will appear here when assigned."));
        }
    }

    function bookingCard(booking) {
        var card = createElement("article", "hct-booking-card");
        var header = createElement("header");
        header.appendChild(createElement("h3", "", booking.booking_id));
        header.appendChild(createElement("span", "hct-booking-status status-" + booking.status, booking.status.replace("_", " ")));
        card.appendChild(header);
        appendBookingDetails(card, booking);
        card.appendChild(createElement("p", "", "Requested: " + displayDate(booking.created_at)));
        return card;
    }

    function loadBookings() {
        var history = document.getElementById("bookingHistory");
        if (!history) return Promise.resolve();
        history.replaceChildren(createElement("p", "hct-empty-state", "Loading bookings…"));
        return request("account-api.php?action=bookings").then(function (result) {
            history.replaceChildren();
            if (!result.bookings.length) {
                history.appendChild(createElement("p", "hct-empty-state", "No bookings yet. Your confirmed requests will appear here."));
                return;
            }
            result.bookings.forEach(function (booking) { history.appendChild(bookingCard(booking)); });
        }).catch(function (error) {
            history.replaceChildren(createElement("p", "hct-empty-state", error.message));
        });
    }

    function initializeProfile() {
        var form = document.getElementById("profileForm");
        if (!form) return;
        if (!state.user) {
            redirectToLogin("profile.php");
            return;
        }
        document.getElementById("profileName").value = state.user.name;
        document.getElementById("profileMobile").value = state.user.mobile;
        document.getElementById("profileEmail").value = state.user.email || "";
        loadBookings();
        document.getElementById("refreshBookings").addEventListener("click", loadBookings);
        form.addEventListener("submit", function (event) {
            event.preventDefault();
            request("account-api.php?action=update-profile", {
                method: "POST",
                body: JSON.stringify({
                    name: document.getElementById("profileName").value.trim(),
                    email: document.getElementById("profileEmail").value.trim()
                })
            }).then(function () {
                state.user.name = document.getElementById("profileName").value.trim();
                state.user.email = document.getElementById("profileEmail").value.trim();
                setMessage("Your profile has been updated.", true);
                setHeaderAccount();
            }).catch(function (error) { setMessage(error.message); });
        });
    }

    function adminBookingCard(booking) {
        var card = bookingCard(booking);
        var form = createElement("form", "hct-admin-booking-form");
        var statusLabel = createElement("label", "", "Booking status");
        var status = document.createElement("select");
        status.name = "status";
        ["pending", "confirmed", "in_progress", "completed", "cancelled"].forEach(function (value) {
            var option = document.createElement("option");
            option.value = value;
            option.textContent = value.replace("_", " ");
            option.selected = value === booking.status;
            status.appendChild(option);
        });
        statusLabel.appendChild(status);
        form.appendChild(statusLabel);

        [
            ["driverName", "Driver name", booking.driver_name || ""],
            ["driverMobile", "Driver mobile", booking.driver_mobile || ""],
            ["driverVehicle", "Driver vehicle", booking.driver_vehicle || ""],
            ["fare", "Fare (₹)", booking.fare === null ? "" : booking.fare]
        ].forEach(function (field) {
            var label = createElement("label", "", field[1]);
            var input = document.createElement("input");
            input.name = field[0];
            input.value = field[2];
            if (field[0] === "fare") {
                input.type = "number";
                input.min = "0";
                input.step = "0.01";
            } else {
                input.type = "text";
                input.maxLength = field[0] === "driverMobile" ? 16 : 120;
            }
            label.appendChild(input);
            form.appendChild(label);
        });

        var save = createElement("button", "hct-account-button", "Save ride updates");
        save.type = "submit";
        form.appendChild(save);
        form.addEventListener("submit", function (event) {
            event.preventDefault();
            save.disabled = true;
            request("account-api.php?action=admin-update-booking", {
                method: "POST",
                body: JSON.stringify({
                    bookingId: booking.booking_id,
                    status: status.value,
                    driverName: form.elements.driverName.value.trim(),
                    driverMobile: form.elements.driverMobile.value.trim(),
                    driverVehicle: form.elements.driverVehicle.value.trim(),
                    fare: form.elements.fare.value
                })
            }).then(function () {
                setMessage("Booking " + booking.booking_id + " was updated.", true);
                return loadAdminCustomer(booking.customer_id);
            }).catch(function (error) {
                setMessage(error.message);
                save.disabled = false;
            });
        });
        card.appendChild(form);
        return card;
    }

    var selectedCustomerId = null;

    function loadAdminCustomer(customerId) {
        var details = document.getElementById("adminCustomerDetails");
        return request("account-api.php?action=admin-customer-bookings&customerId=" + encodeURIComponent(customerId)).then(function (result) {
            selectedCustomerId = Number(result.customer.id);
            details.replaceChildren();
            var summary = createElement("div", "hct-admin-customer-summary");
            var info = createElement("div");
            info.appendChild(createElement("h2", "", result.customer.name));
            info.appendChild(createElement("p", "", result.customer.mobile));
            if (result.customer.email) info.appendChild(createElement("p", "", result.customer.email));
            summary.appendChild(info);
            var block = createElement("button", "hct-account-link-button", Number(result.customer.is_blocked) ? "Unblock customer" : "Block customer");
            block.type = "button";
            block.addEventListener("click", function () {
                block.disabled = true;
                request("account-api.php?action=admin-block", {
                    method: "POST",
                    body: JSON.stringify({ customerId: Number(result.customer.id), blocked: !Number(result.customer.is_blocked) })
                }).then(function () {
                    setMessage(Number(result.customer.is_blocked) ? "Customer unblocked." : "Customer blocked.", true);
                    return loadAdminCustomers();
                }).then(function () { return loadAdminCustomer(customerId); }).catch(function (error) {
                    setMessage(error.message);
                    block.disabled = false;
                });
            });
            summary.appendChild(block);
            details.appendChild(summary);
            var list = createElement("div", "hct-booking-list");
            if (!result.bookings.length) list.appendChild(createElement("p", "hct-empty-state", "This customer has no bookings."));
            result.bookings.forEach(function (booking) {
                booking.customer_id = result.customer.id;
                list.appendChild(adminBookingCard(booking));
            });
            details.appendChild(list);
            document.querySelectorAll(".hct-customer-card").forEach(function (card) {
                card.classList.toggle("is-selected", Number(card.dataset.customerId) === selectedCustomerId);
            });
        }).catch(function (error) { setMessage(error.message); });
    }

    function loadAdminCustomers() {
        var results = document.getElementById("customerResults");
        var query = document.getElementById("customerSearch").value.trim();
        results.replaceChildren(createElement("p", "hct-empty-state", "Loading customers…"));
        return request("account-api.php?action=admin-customers&q=" + encodeURIComponent(query)).then(function (result) {
            results.replaceChildren();
            if (!result.customers.length) {
                results.appendChild(createElement("p", "hct-empty-state", "No matching customers."));
                return;
            }
            result.customers.forEach(function (customer) {
                var card = createElement("button", "hct-customer-card");
                card.type = "button";
                card.dataset.customerId = customer.id;
                var content = createElement("span");
                content.appendChild(createElement("strong", "", customer.name));
                content.appendChild(createElement("small", "", customer.mobile + " · " + customer.booking_count + " booking(s)"));
                card.appendChild(content);
                if (Number(customer.is_blocked)) card.appendChild(createElement("span", "hct-blocked-label", "Blocked"));
                card.addEventListener("click", function () { loadAdminCustomer(customer.id); });
                results.appendChild(card);
            });
            if (selectedCustomerId) {
                document.querySelectorAll(".hct-customer-card").forEach(function (card) {
                    card.classList.toggle("is-selected", Number(card.dataset.customerId) === selectedCustomerId);
                });
            }
        }).catch(function (error) {
            results.replaceChildren(createElement("p", "hct-empty-state", error.message));
        });
    }

    function pushPublicKeyBytes(base64Url) {
        var padding = "=".repeat((4 - base64Url.length % 4) % 4);
        var base64 = (base64Url + padding).replace(/-/g, "+").replace(/_/g, "/");
        var raw = window.atob(base64);
        var output = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i += 1) output[i] = raw.charCodeAt(i);
        return output;
    }

    function initializeAdminPush() {
        var card = document.getElementById("adminPushCard");
        if (!card) return;
        var status = document.getElementById("adminPushStatus");
        var enable = document.getElementById("enableAdminPush");
        var test = document.getElementById("testAdminPush");
        var disable = document.getElementById("disableAdminPush");

        if (!window.isSecureContext || !("serviceWorker" in navigator) || !("PushManager" in window) || !("Notification" in window)) {
            status.textContent = "Phone push alerts require HTTPS and a browser that supports notifications.";
            enable.disabled = true;
            return;
        }

        var registrationPromise = navigator.serviceWorker.register("service-worker.js");
        request("account-api.php?action=push-config").then(function (config) {
            if (!config.vapidPublicKey || !config.senderReady) {
                status.textContent = "Push alerts are not ready on the server yet. Finish the setup in PUSH_NOTIFICATIONS.md.";
                enable.disabled = true;
                return null;
            }
            return registrationPromise.then(function (registration) {
                return registration.pushManager.getSubscription().then(function (subscription) {
                    if (subscription) {
                        enable.hidden = true;
                        test.hidden = false;
                        disable.hidden = false;
                        status.textContent = "This phone is subscribed to booking alerts.";
                    }
                });
            });
        }).catch(function (error) {
            status.textContent = error.message || "Phone alerts could not be initialized.";
        });

        enable.addEventListener("click", function () {
            enable.disabled = true;
            status.textContent = "Waiting for notification permission…";
            var permissionPromise = Notification.permission === "granted"
                ? Promise.resolve("granted")
                : Notification.requestPermission();
            permissionPromise.then(function (permission) {
                if (permission !== "granted") throw new Error("Allow notifications for this site in your phone settings, then try again.");
                return request("account-api.php?action=push-config");
            }).then(function (config) {
                if (!config.vapidPublicKey || !config.senderReady) throw new Error("Push alerts are not ready on the server yet.");
                return registrationPromise.then(function (registration) {
                    return registration.pushManager.getSubscription().then(function (subscription) {
                        return subscription || registration.pushManager.subscribe({
                            userVisibleOnly: true,
                            applicationServerKey: pushPublicKeyBytes(config.vapidPublicKey)
                        });
                    });
                });
            }).then(function (subscription) {
                return request("account-api.php?action=push-subscription", {
                    method: "POST",
                    body: JSON.stringify({ subscription: subscription.toJSON() })
                });
            }).then(function () {
                status.textContent = "Booking alerts are enabled on this phone.";
                enable.hidden = true;
                test.hidden = false;
                disable.hidden = false;
            }).catch(function (error) {
                status.textContent = error.message || "Could not enable phone alerts.";
            }).finally(function () { enable.disabled = false; });
        });

        test.addEventListener("click", function () {
            test.disabled = true;
            status.textContent = "Sending a test alert…";
            request("account-api.php?action=push-test", { method: "POST", body: "{}" })
                .then(function () { status.textContent = "Test alert sent. Check your phone notifications."; })
                .catch(function (error) { status.textContent = error.message || "The test alert could not be sent."; })
                .finally(function () { test.disabled = false; });
        });

        disable.addEventListener("click", function () {
            disable.disabled = true;
            registrationPromise.then(function (registration) { return registration.pushManager.getSubscription(); })
                .then(function (subscription) {
                    if (!subscription) return null;
                    return request("account-api.php?action=push-unsubscribe", {
                        method: "POST",
                        body: JSON.stringify({ endpoint: subscription.endpoint })
                    }).then(function () { return subscription.unsubscribe(); });
                }).then(function () {
                    enable.hidden = false;
                    test.hidden = true;
                    disable.hidden = true;
                    status.textContent = "Booking alerts are turned off on this phone.";
                }).catch(function (error) {
                    status.textContent = error.message || "Could not turn off phone alerts.";
                }).finally(function () { disable.disabled = false; });
        });
    }

    function initializeAdmin() {
        var searchForm = document.getElementById("customerSearchForm");
        if (!searchForm) return;
        if (!state.user || !state.user.isAdmin) {
            redirectToLogin("admin.php");
            return;
        }
        initializeAdminPush();
        searchForm.addEventListener("submit", function (event) {
            event.preventDefault();
            loadAdminCustomers();
        });
        loadAdminCustomers();
    }

    function initializeLogout() {
        document.querySelectorAll("[data-logout], #hctLogout").forEach(function (button) {
            button.addEventListener("click", function () {
                button.disabled = true;
                request("account-api.php?action=logout", { method: "POST", body: "{}" }).then(function () {
                    state.user = null;
                    location.href = "index.html";
                }).catch(function (error) {
                    setMessage(error.message);
                    button.disabled = false;
                });
            });
        });
    }

    window.HCT_AUTH_OPEN = openAuthDialog;
    var loginLink = document.getElementById("hctLoginLink");
    if (loginLink && document.getElementById("hctAuthDialog")) {
        loginLink.addEventListener("click", function (event) {
            if (state.user) return;
            event.preventDefault();
            openAuthDialog();
        });
    }

    state.ready = fetch("account-api.php?action=session", { credentials: "same-origin" })
        .then(decodeResponse)
        .then(function (result) {
            state.csrfToken = result.csrfToken;
            state.user = result.user;
            setHeaderAccount();
            return state;
        })
        .catch(function () {
            state.user = null;
            setHeaderAccount();
            return state;
        });

    window.HCT_AUTH = state;
    window.HCT_AUTH_READY = state.ready;
    state.ready.then(function () {
        initializeLogin();
        initializeLogout();
        initializeProfile();
        initializeAdmin();
    });
})();
