(function () {

    "use strict";



    var config = window.HCT_CONFIG;

    var form = document.getElementById("bookingForm");

    var customerForm = document.getElementById("customerForm");

    var dialog = document.getElementById("bookingDialog");

    var receiptDialog = document.getElementById("bookingReceiptDialog");

    var carDetailsDialog = document.getElementById("carDetailsDialog");

    var pickup = document.getElementById("pickupLocation");

    var drop = document.getElementById("dropLocation");

    var destinationField = document.getElementById("destinationField");

    var pickupDate = document.getElementById("pickupDate");

    var pickupTime = document.getElementById("pickupTime");

    var passengers = document.getElementById("passengers");

    var oneWaySelector = document.getElementById("oneWaySelector");

    var dropSelector = document.getElementById("dropSelector");

    var roundTripSelector = document.getElementById("roundTripSelector");

    var tripTypeField = document.getElementById("tripTypeField");

    var acTypeSelector = document.getElementById("acType");

    var rentalHoursSelector = document.getElementById("rentalHours");

    var routeDetails = null;
    var localPickupDistanceKm = null;
    var localRadiusRequiresManual = false;
    var localRadiusCheckFailed = false;

    var tripType = "one-way";

    var outstationMode = "only_drop";

    var serviceType = "local";

    tripTypeField.hidden = serviceType === "local" || serviceType === "rental" || serviceType === "airport";

    var bookingMode = "now";

    var locationDetails = { pickup: null, destination: null };

    var locationTypeConfirmed = false;

    var selectedVehicle = null;

    var selectedAcTypes = {};

    var pricing = null;

    var isSubmitting = false;

    var isSearchingCars = false;

    var pendingServiceType = null;

    var outstationDistanceThresholdKm = 20;

    var locationRequestId = 0;

    var settingPickupFromCurrentLocation = false;



    function localDateValue(date) {

        return date.getFullYear() + "-" + String(date.getMonth() + 1).padStart(2, "0") + "-" + String(date.getDate()).padStart(2, "0");

    }



    function formatTimeOption(value) {

        var parts = value.split(":");

        var hour = Number(parts[0]);

        var minute = parts[1];

        var suffix = hour < 12 ? "am" : "pm";

        var displayHour = hour % 12 || 12;

        return String(displayHour).padStart(2, "0") + ":" + minute + " " + suffix;

    }



    function populateTimeOptions(select, dateValue, earliestDateTime, selectedValue) {

        select.replaceChildren();

        var placeholder = document.createElement("option");

        placeholder.value = "";

        placeholder.textContent = "Select time";

        select.appendChild(placeholder);



        if (!dateValue) return;

        var dateParts = dateValue.split("-").map(Number);

        var selectedAvailable = false;

        for (var minuteOfDay = 0; minuteOfDay < 24 * 60; minuteOfDay += 30) {

            var hour = Math.floor(minuteOfDay / 60);

            var minute = minuteOfDay % 60;

            var optionDateTime = new Date(dateParts[0], dateParts[1] - 1, dateParts[2], hour, minute);

            if (earliestDateTime && optionDateTime <= earliestDateTime) continue;



            var value = String(hour).padStart(2, "0") + ":" + String(minute).padStart(2, "0");

            var option = document.createElement("option");

            option.value = value;

            option.textContent = formatTimeOption(value);

            select.appendChild(option);

            if (value === selectedValue) selectedAvailable = true;

        }

        select.value = selectedAvailable ? selectedValue : "";

    }



    function setExactTimeOption(select, value) {

        select.replaceChildren();

        var option = document.createElement("option");

        option.value = value;

        option.textContent = formatTimeOption(value);

        select.appendChild(option);

        select.value = value;

    }



    function setDepartureDateTime(date, time, notify) {

        pickupDate._flatpickr.setDate(date, false, "Y-m-d");

        setExactTimeOption(pickupTime, time);

        if (notify) {

            pickupDate.dispatchEvent(new Event("input", { bubbles: true }));

            pickupTime.dispatchEvent(new Event("input", { bubbles: true }));

        }

    }



    function updateImmediateDeparture(notify) {

        var now = new Date();

        setDepartureDateTime(

            localDateValue(now),

            String(now.getHours()).padStart(2, "0") + ":" + String(now.getMinutes()).padStart(2, "0"),

            notify

        );

    }



    function initDateTimePickers() {

        if (typeof window.flatpickr !== "function") return;



        var departureDatePicker = flatpickr(pickupDate, {

            dateFormat: "Y-m-d",

            allowInput: true,

            minDate: "today",

            disableMobile: true,

            onChange: function (dates, dateString) {

                if (bookingMode === "later") {

                    var earliest = dateString === localDateValue(new Date()) ? new Date() : null;

                    populateTimeOptions(pickupTime, dateString, earliest, pickupTime.value);

                    if (!pickupTime.value) pickupTime.selectedIndex = pickupTime.options.length > 1 ? 1 : 0;

                }

                pickupDate.dispatchEvent(new Event("input", { bubbles: true }));

            }

        });

        pickupDate._flatpickr = departureDatePicker;



        updateImmediateDeparture(false);

    }



    function money(value) {

        return new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR", maximumFractionDigits: 2 }).format(value);

    }



    function isNightDeparture() {

        var timeValue = pickupTime.value;

        if (bookingMode === "now") {

            var now = new Date();

            timeValue = String(now.getHours()).padStart(2, "0") + ":" + String(now.getMinutes()).padStart(2, "0");

        }

        var parts = String(timeValue || "").split(":");

        if (parts.length < 2) return false;

        var hour = Number(parts[0]);

        return Number.isFinite(hour) && (hour >= 22 || hour < 6);

    }



    function formatFareKm(value) {

        return Number(value).toFixed(3).replace(/\.?0+$/, "");

    }



    function distanceChargeLabel(quote) {

        return "Distance (" + formatFareKm(quote.distanceKm) + " - "

            + formatFareKm(quote.includedKm) + " = " + formatFareKm(quote.additionalKm)

            + " km) * " + money(quote.additionalKmRate);

    }



    function formatBookingDateTime(dateValue, timeValue) {

        var dateParts = String(dateValue || "").split("-");

        var timeParts = String(timeValue || "").split(":");

        if (dateParts.length !== 3 || timeParts.length < 2) {

            return String(dateValue || "") + " " + String(timeValue || "");

        }

        var hour = Number(timeParts[0]);

        var minute = Number(timeParts[1]);

        if (!Number.isInteger(hour) || !Number.isInteger(minute) || hour < 0 || hour > 23 || minute < 0 || minute > 59) {

            return String(dateValue || "") + " " + String(timeValue || "");

        }

        var displayHour = hour % 12 || 12;

        var meridiem = hour >= 12 ? "PM" : "AM";

        return dateParts[2] + "-" + dateParts[1] + "-" + dateParts[0] + " "

            + String(displayHour).padStart(2, "0") + ":" + String(minute).padStart(2, "0") + " " + meridiem;

    }



    function additionalKmRateLabel(quote) {

        return money(quote.additionalKmRate) + " / KM";

    }



    function findLocalFixedRoute(origin, destination) {

        if (!pricing || !pricing.local.fixedRoutes) return null;

        function normalize(location) {

            return location.trim().toLowerCase().replace(/[^a-z0-9]+/g, "");

        }

        var normalizedOrigin = normalize(origin);

        var normalizedDestination = normalize(destination);

        return pricing.local.fixedRoutes.find(function (fixedRoute) {

            var pickup = normalize(fixedRoute.pickup);

            var target = normalize(fixedRoute.destination);

            return (normalizedOrigin === pickup && normalizedDestination === target) ||

                (fixedRoute.bidirectional && normalizedOrigin === target && normalizedDestination === pickup);

        }) || null;

    }



    function formatDuration(minutes) {

        var totalMinutes = Math.max(1, Math.round(minutes));

        var hours = Math.floor(totalMinutes / 60);

        var remainingMinutes = totalMinutes % 60;

        return hours ? hours + "h " + remainingMinutes + "m" : totalMinutes + " min";

    }



    function normalizeCity(city) {

        return city.trim().toLowerCase().replace(/[\s.,]+/g, " ");

    }



    function requestCurrentLocation(forceReplace) {

        var locationButton = document.getElementById("useCurrentLocation");

        var message = document.getElementById("formMessage");

        var requestId = ++locationRequestId;

        if (!navigator.geolocation) {

            message.textContent = "Current location is unavailable in this browser. Enter your pickup address manually.";

            return;

        }

        locationButton.disabled = true;

        message.textContent = "Finding your current location…";

        navigator.geolocation.getCurrentPosition(function (position) {

            if (requestId !== locationRequestId || (!forceReplace && pickup.value.trim())) {

                locationButton.disabled = false;

                return;

            }

            window.HCTMaps.reverseGeocode(position.coords.latitude, position.coords.longitude).then(function (result) {

                if (requestId !== locationRequestId || (!forceReplace && pickup.value.trim())) return;

                pickup.value = result.address;

                settingPickupFromCurrentLocation = true;

                pickup.dispatchEvent(new Event("input", { bubbles: true }));

                settingPickupFromCurrentLocation = false;

                pickup.dispatchEvent(new Event("change", { bubbles: true }));

                pickup.dispatchEvent(new CustomEvent("hct:place-resolved", {

                    bubbles: true,

                    detail: result.place

                }));

                message.textContent = "Pickup set to your current location. You can edit it or enter another address.";

            }).catch(function () {

                if (requestId !== locationRequestId) return;

                message.textContent = "We couldn't find an address for your current location. Enter your pickup manually or try again.";

            }).finally(function () {

                locationButton.disabled = false;

            });

        }, function (error) {

            if (requestId !== locationRequestId) return;

            locationButton.disabled = false;

            message.textContent = error.code === error.PERMISSION_DENIED

                ? "Location access was denied. Enter your pickup manually or allow location access and try again."

                : error.code === error.TIMEOUT

                    ? "Getting your location timed out. Enter your pickup manually or try again."

                    : "We couldn't get your current location. Enter your pickup manually or try again.";

        }, {

            enableHighAccuracy: true,

            maximumAge: 60000,

            timeout: 12000

        });

    }



    function detectedServiceType() {

        var pickupPlace = locationDetails.pickup;

        var destinationPlace = locationDetails.destination;

        if ((pickupPlace && pickupPlace.isAirport) || (destinationPlace && destinationPlace.isAirport)) {

            return "airport";

        }

        if (serviceType === "rental") return "rental";

        if (rentalHoursSelector.value && selectedVehicle && selectedVehicle.rentalOption) return "rental";

        if (serviceType !== "airport" && routeDetails && routeDetails.outboundKm > outstationDistanceThresholdKm) {

            return "outstation";

        }

        if (pickupPlace && destinationPlace && pickupPlace.city && destinationPlace.city) {

            var pickupCity = normalizeCity(pickupPlace.city);

            var destinationCity = normalizeCity(destinationPlace.city);

            if (!pickupCity || !destinationCity) return "";

            return pickupCity === destinationCity

                ? "local"

                : "outstation";

        }

        return "";

    }



    function setServiceType(nextType, automatic, preserveRoute) {

        if (!pricing || !pricing.bookingTypes[nextType]) return false;

        var changed = serviceType !== nextType;

        serviceType = nextType;

        tripTypeField.hidden = serviceType === "local" || serviceType === "rental" || serviceType === "airport";

        oneWaySelector.hidden = serviceType === "outstation";

        dropSelector.hidden = serviceType !== "outstation";

        if (serviceType === "outstation" && outstationMode === "up_down") outstationMode = "only_drop";

        if (serviceType === "airport" && tripType !== "round-trip") {
            setTripType("round-trip", preserveRoute);
        } else if ((tripTypeField.hidden || serviceType === "outstation") && tripType !== "one-way") {
            setTripType("one-way", preserveRoute);
        }

        locationTypeConfirmed = !automatic;

        document.querySelectorAll(".hct-trip-tab").forEach(function (tab) {

            var active = tab.dataset.service === nextType;

            tab.classList.toggle("is-active", active);

            tab.setAttribute("aria-pressed", String(active));

        });

        document.getElementById("acTypeField").hidden = true;

        acTypeSelector.required = false;

        if (serviceType !== "outstation") acTypeSelector.value = "";

        destinationField.hidden = serviceType === "rental";

        drop.required = serviceType !== "rental";

        document.getElementById("mapFrame").hidden = serviceType === "rental";

        document.getElementById("tripTypeValue").textContent = serviceType === "outstation"

            ? (outstationMode === "up_down" ? "Round trip" : outstationMode === "only_drop" ? "Drop" : "One way")

            : (tripType === "round-trip" ? "Round trip" : "One way");



        if (changed) {

            if (!preserveRoute) document.getElementById("availableCarsPanel").hidden = true;

            renderVehicles();

            if (!preserveRoute) clearRouteState();

        }

        updateRentalPackages();

        updateBookButton();

        return true;

    }



    function selectServiceTab(nextType) {

        if (!pricing) {

            pendingServiceType = nextType;

            document.getElementById("formMessage").textContent = "Trip options are still loading. Your selection will be applied shortly.";

            return;

        }

        if (!pricing.bookingTypes[nextType]) return;



        var changed = serviceType !== nextType;

        if (!setServiceType(nextType, false)) return;

        if (changed) {

            pickup.value = "";

            drop.value = "";

            pickup.dispatchEvent(new Event("input", { bubbles: true }));

            drop.dispatchEvent(new Event("input", { bubbles: true }));

            locationTypeConfirmed = true;

        }



        var detectedType = detectedServiceType();

        document.getElementById("formMessage").textContent = detectedType && detectedType !== serviceType

            ? "The selected locations indicate " + detectedType + ". Please use the detected trip type."

            : serviceType === "airport"

                ? "Airport fare is calculated for the round-trip distance at the vehicle's per-kilometre rate."

                : "Trip type confirmed. Enter your locations and journey details, then calculate the route.";

    }



    function detectServiceType() {

        var detectedType = detectedServiceType();



        if (detectedType) {

            if (setServiceType(detectedType, true)) {

                document.getElementById("formMessage").textContent =

                    "Trip type detected: " + detectedType.charAt(0).toUpperCase() + detectedType.slice(1) + ".";

            }

            return;

        }



        locationTypeConfirmed = true;

        updateBookButton();

    }



    function selectedTrip() {

        var isRoundTrip = tripType === "round-trip";

        return {

            tripType: tripType,

            isRoundTrip: isRoundTrip,

            serviceType: serviceType,

            bookingMode: bookingMode,

            pickup: pickup.value.trim(),

            destination: serviceType === "rental" ? "To be confirmed (rental)" : drop.value.trim(),

            departureDate: pickupDate.value,

            departureTime: pickupTime.value,

            returnDate: "",

            returnTime: "",

            returnDateTime: "",

            acType: selectedVehicle && selectedVehicle.acType ? selectedVehicle.acType : "",

            tripMode: serviceType === "outstation" ? outstationMode : "",

            rentalHours: serviceType === "rental" ? Number(rentalHoursSelector.value) : null,

            passengers: Number(passengers.value),

            locationDetection: {

                pickup: locationDetails.pickup,

                destination: locationDetails.destination,

                manualConfirmation: locationTypeConfirmed

            }

        };

    }



    function calculateFareFor(vehicle, acTypeOverride) {

        if (!pricing || (!routeDetails && serviceType !== "rental") || !vehicle) return null;

        var isRoundTrip = tripType === "round-trip";

        var vehicleIdForPricing = vehicle.inventoryVehicleId || vehicle.id;

        var selectedAcType = serviceType === "local"

            ? vehicle.acType || acTypeOverride || "ac"

            : serviceType === "outstation" || serviceType === "rental"

                ? vehicle.acType || acTypeOverride || acTypeSelector.value

                : "";



        var routeDistanceKm = routeDetails

            ? routeDetails.outboundKm + (isRoundTrip ? (serviceType === "local" ? routeDetails.returnKm : routeDetails.outboundKm) : 0)

            : 0;

        var tripMode = serviceType === "outstation" ? outstationMode : (isRoundTrip ? "up_down" : "only_drop");

        var distanceKm = serviceType === "outstation" && !isRoundTrip

            ? routeDetails.outboundKm * (tripMode === "only_drop" ? 2 : 1)

            : routeDistanceKm;

        var quote = {

            bookingType: serviceType,

            vehicleName: vehicle.displayName || vehicle.name,

            isRoundTrip: isRoundTrip,

            acType: selectedAcType || null,

            tripMode: serviceType === "outstation" ? tripMode : null,

            routeDistanceKm: Math.round(routeDistanceKm * 1000) / 1000,

            distanceKm: Math.round(distanceKm * 1000) / 1000,

            includedKm: 0,

            additionalKm: 0,

            baseFare: 0,

            additionalKmRate: 0,

            additionalKmCharge: 0,

            nightCharge: 0,

            totalFare: null,

            farePending: false,

            confirmationNotes: []

        };



        if (serviceType === "outstation") {

            var vehicleId = vehicle.inventoryVehicleId || vehicle.id;

            var vehiclePricing = pricing.outstation.vehicles[vehicleId];

            var modePricing = vehiclePricing && vehiclePricing[tripMode === "one_way" ? "only_drop" : tripMode];

            if (!vehiclePricing) {

                quote.farePending = true;

                quote.confirmationNotes.push("Outstation pricing is not configured for " + vehicle.name + ".");

                return quote;

            }

            if (vehiclePricing.status === "pending") {

                quote.farePending = true;

                quote.confirmationNotes.push(vehiclePricing.reason);

                return quote;

            }

            if (!modePricing || modePricing.status !== "confirmed") {

                quote.farePending = true;

                quote.confirmationNotes.push(modePricing && modePricing.reason

                    ? modePricing.reason

                    : "Outstation pricing is not confirmed for this trip mode.");

                return quote;

            }

            var outstationPackages = pricing.outstation.packageOptions || [];

            if (Array.isArray(outstationPackages) && outstationPackages.length && selectedAcType) {

                var selectedPackage = null;

                outstationPackages.forEach(function (packageOption) {

                    var cabPrices = packageOption.pricesByVehicle && packageOption.pricesByVehicle[vehicleId];

                    if (cabPrices && !cabPrices.enabled) return;

                    if (!selectedPackage || Number(packageOption.kmLimit) <= distanceKm) selectedPackage = packageOption;

                });

                if (!selectedPackage) {

                    quote.farePending = true;

                    quote.confirmationNotes.push("Outstation package pricing is disabled for " + vehicle.name + ".");

                    return quote;

                }

                quote.calculationMode = "outstation_package";

                quote.packageHours = Number(selectedPackage.hours);

                quote.packageKmLimit = Number(selectedPackage.kmLimit);

                quote.includedKm = quote.packageKmLimit;

                var packagePriceKey = tripMode === "up_down" ? "roundTripPrice" : tripMode === "only_drop" ? "dropPrice" : "oneWayPrice";

                var cabPackagePrices = selectedPackage.pricesByVehicle && selectedPackage.pricesByVehicle[vehicleId];

                if (cabPackagePrices && !cabPackagePrices.enabled) {

                    quote.farePending = true;

                    quote.confirmationNotes.push("Outstation package pricing is disabled for " + vehicle.name + ".");

                    return quote;

                }

                var selectedPackagePrices = cabPackagePrices || selectedPackage;

                if (packagePriceKey === "dropPrice" && !selectedPackagePrices.dropPrice) packagePriceKey = "oneWayPrice";

                quote.baseFare = Number(selectedPackagePrices[packagePriceKey][selectedAcType]);

                var packageExtraKmRate = selectedPackagePrices.extraKmRate;

                quote.additionalKmRate = Number(packageExtraKmRate && typeof packageExtraKmRate === "object"

                    ? packageExtraKmRate[selectedAcType]

                    : packageExtraKmRate);

                quote.additionalHours = Math.max(0, Math.ceil((routeDetails ? routeDetails.durationMinutes : 0) / 60) - quote.packageHours);

                quote.additionalHourRate = Number(selectedPackagePrices.extraHourRate);

                quote.additionalHourCharge = Math.round(quote.additionalHours * quote.additionalHourRate * 100) / 100;

                quote.additionalKm = Math.round(Math.max(0, distanceKm - quote.includedKm) * 1000) / 1000;

                quote.additionalKmCharge = Math.round(quote.additionalKm * quote.additionalKmRate * 100) / 100;

                var configuredNightCharge = selectedPackagePrices.nightCharge !== undefined

                    ? selectedPackagePrices.nightCharge

                    : (pricing.outstation.nightCharge !== undefined ? pricing.outstation.nightCharge : 150);

                quote.nightCharge = isNightDeparture() ? Number(configuredNightCharge) : 0;

                quote.totalFare = Math.round((quote.baseFare + quote.additionalKmCharge + quote.additionalHourCharge + quote.nightCharge) * 100) / 100;

                return quote;

            }

            if (modePricing.calculationMode === "base_plus_per_km") {

                var baseFareByAcType = modePricing.baseFare;

                var additionalRateByAcType = modePricing.additionalKmRate;

                if (!baseFareByAcType || typeof baseFareByAcType !== "object"

                    || !additionalRateByAcType || typeof additionalRateByAcType !== "object"

                    || !selectedAcType

                    || !Object.prototype.hasOwnProperty.call(baseFareByAcType, selectedAcType)

                    || !Object.prototype.hasOwnProperty.call(additionalRateByAcType, selectedAcType)) {

                    quote.farePending = true;

                    quote.confirmationNotes.push("A confirmed AC/Non-AC rate is not available for this vehicle.");

                    return quote;

                }

                quote.calculationMode = "base_plus_per_km";

                quote.includedKm = Number(modePricing.includedKm);

                quote.baseFare = Number(baseFareByAcType[selectedAcType]);

                quote.additionalKmRate = Number(additionalRateByAcType[selectedAcType]);

                quote.additionalKm = Math.round(Math.max(0, distanceKm - quote.includedKm) * 1000) / 1000;

                quote.additionalKmCharge = Math.round(quote.additionalKm * quote.additionalKmRate * 100) / 100;

                quote.nightCharge = isNightDeparture() ? Number(pricing.outstation.nightCharge || 0) : 0;

                quote.totalFare = Math.round((quote.baseFare + quote.additionalKmCharge + quote.nightCharge) * 100) / 100;

                return quote;

            }

            var perKmRateByAcType = modePricing.perKmRate;

            if (!perKmRateByAcType || typeof perKmRateByAcType !== "object"

                || !selectedAcType

                || !Object.prototype.hasOwnProperty.call(perKmRateByAcType, selectedAcType)) {

                quote.farePending = true;

                quote.confirmationNotes.push("A confirmed AC/Non-AC rate is not available for this vehicle.");

                return quote;

            }

            var exceedsMaximumDistance = tripMode !== "up_down" &&

                distanceKm > Number(modePricing.maximumDistanceKm);

            if (exceedsMaximumDistance) {

                quote.farePending = true;

                quote.confirmationNotes.push("The Outstation rate beyond " + modePricing.maximumDistanceKm + " km per leg is not confirmed.");

                return quote;

            }

            quote.additionalKmRate = Number(perKmRateByAcType[selectedAcType]);

            quote.calculationMode = modePricing.calculationMode || "per_km";

            quote.additionalKm = Math.round(distanceKm * 100) / 100;

            quote.additionalKmCharge = Math.round(quote.additionalKm * quote.additionalKmRate * 100) / 100;

            quote.nightCharge = isNightDeparture() ? Number(pricing.outstation.nightCharge || 0) : 0;

            quote.totalFare = quote.additionalKmCharge + quote.nightCharge;

            return quote;

        } else if (serviceType === "local") {

            var fixedRoute = findLocalFixedRoute(pickup.value, drop.value);

            if (fixedRoute) {

                quote.fixedRouteFare = true;

                quote.fixedRouteId = fixedRoute.id;

                quote.fixedRouteLabel = fixedRoute.pickup + " to " + fixedRoute.destination;

                quote.includedKm = quote.distanceKm;

                quote.baseFare = Number(isRoundTrip ? fixedRoute.roundTripFare : fixedRoute.oneWayFare);

                quote.totalFare = quote.baseFare;

                return quote;

            }

            var localVehicleRates = pricing.local.vehicleRates && pricing.local.vehicleRates[vehicleIdForPricing];

            if (localVehicleRates) {

                quote.includedKm = Number(localVehicleRates.includedKm);

                var localBaseFare = localVehicleRates.baseFareByAcType || {};

                var localKmRates = localVehicleRates.additionalKmRate || {};

                quote.baseFare = Number(localBaseFare[selectedAcType] !== undefined

                    ? localBaseFare[selectedAcType] : localVehicleRates.baseFare);

                quote.additionalKmRate = Number(localKmRates[selectedAcType] !== undefined

                    ? localKmRates[selectedAcType] : localKmRates.ac);

            } else {

                quote.includedKm = Number(pricing.local.includedKm);

                quote.baseFare = Number(pricing.local.baseFare);

                quote.additionalKmRate = Number(pricing.local.additionalKmRate);

            }

            quote.additionalKm = Math.round(Math.max(0, quote.distanceKm - quote.includedKm) * 1000) / 1000;

            quote.additionalKmCharge = Math.round(quote.additionalKm * quote.additionalKmRate * 100) / 100;

            quote.oneWayFare = isRoundTrip || quote.distanceKm < 14 || quote.distanceKm >= 20 ? 0 : Number(localVehicleRates && localVehicleRates.oneWayFare !== undefined ? localVehicleRates.oneWayFare : (pricing.local.oneWayFare || 0));

            quote.totalFare = Math.round((quote.baseFare + quote.additionalKmCharge + quote.oneWayFare) * 100) / 100;

            return quote;

        } else if (serviceType === "airport") {

            quote.distanceKm = Math.round(routeDetails.outboundKm * 2 * 100) / 100;

            var airportBandsByVehicle = pricing.airport.vehicleBands || {};

            var airportBands = airportBandsByVehicle[vehicleIdForPricing];

            if (Array.isArray(airportBands) && airportBands.length) {

                var targetBandKm = quote.distanceKm <= 30 ? 30 : (quote.distanceKm <= 60 ? 60 : 100);

                var airportBand = airportBands.find(function (band) {

                    return Number(band.maximumKm) === targetBandKm;

                });

                if (!airportBand) airportBand = airportBands[airportBands.length - 1];

                quote.includedKm = 0;

                quote.baseFare = 0;

                quote.additionalKmRate = Number(airportBand.additionalKmRate);

                quote.additionalKm = quote.distanceKm;

                quote.additionalKmCharge = Math.round(quote.additionalKm * quote.additionalKmRate * 100) / 100;

                quote.totalFare = quote.additionalKmCharge;

            } else {

                quote.additionalKm = quote.distanceKm;

                var airportVehicleRates = pricing.airport.ratePerKmByVehicle || {};

                quote.additionalKmRate = Number(

                    Object.prototype.hasOwnProperty.call(airportVehicleRates, vehicleIdForPricing)

                        ? airportVehicleRates[vehicleIdForPricing]

                        : pricing.airport.ratePerKm

                );

                quote.additionalKmCharge = Math.round(quote.distanceKm * quote.additionalKmRate * 100) / 100;

                quote.totalFare = quote.additionalKmCharge;

            }

            return quote;

        } else {

            var option = pricing.rental.priceOptions.find(function (item) {

                return item.id === vehicle.rentalOption;

            });

            var packageOption = option && option.packages.find(function (item) {

                return Number(item.hours) === Number(rentalHoursSelector.value);

            });

            if (!packageOption) return null;

            quote.vehicleName = vehicle.displayName || pricing.rental.vehicleCategory;

            quote.rentalHours = Number(packageOption.hours);

            quote.rentalOption = option.id;

            quote.includedKm = Number(packageOption.includedKm);

            var packagePrice = packageOption.priceByAcType && packageOption.priceByAcType[selectedAcType];

            if (packagePrice === undefined) packagePrice = packageOption.price;

            if (!Number.isFinite(Number(packagePrice))) {

                quote.farePending = true;

                quote.confirmationNotes.push("The selected rental AC/Non-AC price is unavailable.");

                return quote;

            }

            quote.baseFare = Number(packagePrice);

            quote.additionalKm = Math.round(Math.max(0, quote.distanceKm - quote.includedKm) * 1000) / 1000;

            if (pricing.rental.additionalKmRate !== null && pricing.rental.additionalKmRate !== undefined) {

                quote.additionalKmRate = Number(pricing.rental.additionalKmRate);

                quote.additionalKmCharge = Math.round(quote.additionalKm * quote.additionalKmRate * 100) / 100;

            }

            quote.totalFare = Math.round((quote.baseFare + quote.additionalKmCharge) * 100) / 100;

            return quote;

        }



        quote.additionalKm = Math.round(Math.max(0, quote.distanceKm - quote.includedKm) * 1000) / 1000;

        quote.additionalKmCharge = Math.round(quote.additionalKm * quote.additionalKmRate * 100) / 100;

        quote.totalFare = Math.round((quote.baseFare + quote.additionalKmCharge) * 100) / 100;

        return quote;

    }



    function debugFare(eventName, details) {

        if (new URLSearchParams(window.location.search).get("debugFare") === "1") {

            console.debug("[HCT fare]", eventName, details);

        }

    }



    function fareFor(vehicle, acTypeOverride) {

        var quote = calculateFareFor(vehicle, acTypeOverride);

        if (quote && vehicle) {

            debugFare("vehicle quote", {

                tripType: tripType,

                isRoundTrip: tripType === "round-trip",

                returnDateTime: "",

                serviceType: serviceType,

                vehicleId: vehicle.inventoryVehicleId || vehicle.id,

                vehicleName: vehicle.displayName || vehicle.name,

                acType: quote.acType,

                outboundKm: routeDetails ? routeDetails.outboundKm : null,

                returnKm: routeDetails ? routeDetails.returnKm : null,

                totalJourneyKm: quote.routeDistanceKm,

                fareDistanceKm: quote.distanceKm,

                includedMinimumKm: quote.includedKm,

                perKmRate: quote.additionalKmRate,

                finalFare: quote.totalFare,

                farePending: quote.farePending,

                confirmationNotes: quote.confirmationNotes

            });

        }

        return quote;

    }



    function localTripSettings() {
        return pricing && pricing.localTripServiceSettings ? pricing.localTripServiceSettings : {
            branchName: "Katpadi Branch",
            branchAddress: "Katpadi, Vellore, Tamil Nadu, India",
            latitude: 12.9698,
            longitude: 79.1455,
            maxRadiusKm: 6,
            radiusEnabled: true,
            callNumber: "0416 2999 669",
            whatsappNumber: "919113052636"
        };
    }

    function manualLocalConfirmationRequired() {
        return serviceType === "local" && (localRadiusRequiresManual || localRadiusCheckFailed);
    }

    function refreshLocalRadiusNotice() {
        var notice = document.getElementById("localServiceRadiusNotice");
        if (!notice) return;
        var show = manualLocalConfirmationRequired();
        notice.hidden = !show;
        if (!show) return;

        var settings = localTripSettings();
        var branchName = settings.branchName || "Katpadi Branch";
        var radius = Number(settings.maxRadiusKm) || 6;
        var radiusText = radius.toFixed(2).replace(/\.00$/, "").replace(/(\.\d)0$/, "$1");
        var tamilMessage = document.getElementById("localRadiusTamil");
        var englishMessage = document.getElementById("localRadiusEnglish");
        var distanceLabel = document.getElementById("localRadiusDistance");
        var callLink = document.getElementById("localRadiusCall");
        var whatsappLink = document.getElementById("localRadiusWhatsapp");

        tamilMessage.textContent = localRadiusCheckFailed
            ? "எங்கள் " + branchName + " கிளையிலிருந்து சாலை தூரத்தை சரிபார்க்க முடியவில்லை. உங்கள் Local Trip பயணத்தை உறுதிப்படுத்த எங்களை தொடர்பு கொள்ளுங்கள்."
            : "உங்கள் Pickup Location எங்கள் " + branchName + " கிளையிலிருந்து " + radiusText + " KM-க்கு மேல் உள்ளது. உங்கள் பயணத்தை உறுதிப்படுத்த எங்களை தொடர்பு கொள்ளுங்கள்.";
        englishMessage.textContent = localRadiusCheckFailed
            ? "We couldn't verify the road distance from " + branchName + ". Please contact us to confirm your Local Trip booking."
            : "Your pickup location is outside our " + radiusText + " KM service radius. Please contact us to confirm your booking.";
        distanceLabel.textContent = localRadiusCheckFailed
            ? "Distance from " + branchName + ": Unable to verify"
            : "Distance from " + branchName + ": " + localPickupDistanceKm.toFixed(2) + " KM";

        var callNumber = String(settings.callNumber || "0416 2999 669");
        var whatsappNumber = String(settings.whatsappNumber || "919113052636").replace(/\D/g, "");
        callLink.href = "tel:" + callNumber.replace(/[^0-9+]/g, "");
        callLink.textContent = "CALL NOW – " + callNumber;

        var quote = selectedVehicle ? fareFor(selectedVehicle) : null;
        var vehicleName = selectedVehicle ? (selectedVehicle.displayName || selectedVehicle.name) : "Not selected";
        var acLabel = quote && quote.acType ? (quote.acType === "ac" ? "AC" : "Non-AC") : "Not selected";
        var estimatedFare = quote && !quote.farePending ? money(quote.totalFare) : "Please confirm";
        var branchDistance = localRadiusCheckFailed ? "Unable to verify" : localPickupDistanceKm.toFixed(2) + " KM";
        var tripDistance = routeDetails ? routeDetails.distanceKm.toFixed(2) + " KM" : "Please confirm";
        var message = [
            "Hello Hanuman Call Taxi,",
            "",
            "I would like to confirm a Local Trip booking.",
            "",
            "Pickup Location: " + pickup.value.trim(),
            "Drop Location: " + drop.value.trim(),
            "Distance from Katpadi Branch: " + branchDistance,
            "Trip Distance: " + tripDistance,
            "Vehicle: " + vehicleName,
            "AC Type: " + acLabel,
            "Estimated Fare: " + estimatedFare,
            "",
            "Please confirm vehicle availability and final fare."
        ].join("\n");
        whatsappLink.href = "https://wa.me/" + whatsappNumber + "?text=" + encodeURIComponent(message);
    }

    function availableVehicles() {

        if (!pricing || !pricing.bookingTypes[serviceType]) return [];

        var availabilityTrip = serviceType === "outstation"

            ? (tripType === "round-trip" ? "outstation_round" : "outstation_oneway")

            : serviceType;

        function cabIsEnabled(vehicleId) {

            var rules = pricing.cabAvailability || {};

            var tripRules = rules[availabilityTrip] || rules[serviceType];

            return !tripRules || !Object.prototype.hasOwnProperty.call(tripRules, vehicleId) || tripRules[vehicleId];

        }

        if (serviceType === "rental") {

            var rentalOption = pricing.rental.priceOptions[0];

            if (!rentalOption) return [];

            return config.vehicles.filter(function (vehicle) {

                return cabIsEnabled(vehicle.id) && Object.prototype.hasOwnProperty.call(pricing.vehicles, vehicle.id);

            }).map(function (vehicle) {

                var acOptions = pricing.vehicleAcOptions[vehicle.id] || [];

                var selectedAcType = selectedAcTypes[vehicle.id];

                return {

                    id: "rental_" + vehicle.id,

                    inventoryVehicleId: vehicle.id,

                    name: vehicle.name,

                    displayName: vehicle.name,

                    category: vehicle.category,

                    seats: vehicle.seats,

                    image: vehicle.image,

                    rentalOption: (pricing.rental.priceOptions.find(function (p) { return p.id === vehicle.id; }) || rentalOption).id,

                    acType: acOptions.indexOf(selectedAcType) !== -1

                        ? selectedAcType

                        : acOptions.indexOf("ac") !== -1 ? "ac" : acOptions[0] || "",

                    acOptions: acOptions

                };

            });

        }

        if (serviceType !== "outstation") {

            return config.vehicles.filter(function (vehicle) {

                var isUnavailableForLocalTrip = serviceType === "local" &&

                    ["tavera", "innova_standard", "innova"].indexOf(vehicle.id) !== -1;

                return !isUnavailableForLocalTrip &&

                    cabIsEnabled(vehicle.id) &&

                    Object.prototype.hasOwnProperty.call(pricing.vehicles, vehicle.id);

            }).map(function (vehicle) {

                var acOptions = pricing.vehicleAcOptions[vehicle.id] || [];

                return Object.assign({}, vehicle, {

                    displayName: vehicle.name,

                    acType: serviceType === "local"

                        ? (acOptions.indexOf(selectedAcTypes[vehicle.id]) !== -1

                            ? selectedAcTypes[vehicle.id]

                            : acOptions.indexOf("ac") !== -1 ? "ac" : acOptions[0] || "")

                        : ""

                });

            });

        }

        return config.vehicles.reduce(function (vehicles, vehicle) {

            if (!cabIsEnabled(vehicle.id) || !Object.prototype.hasOwnProperty.call(pricing.vehicles, vehicle.id)) return vehicles;

            var acOptions = pricing.vehicleAcOptions[vehicle.id] || [];

            var acType = acOptions.indexOf(selectedAcTypes[vehicle.id]) !== -1

                ? selectedAcTypes[vehicle.id]

                : acOptions.indexOf("ac") !== -1 ? "ac" : acOptions[0] || "";

            vehicles.push(Object.assign({}, vehicle, {

                inventoryVehicleId: vehicle.id,

                acType: acType,

                displayName: vehicle.name

            }));

            return vehicles;

        }, []);

    }



    function renderVehicles(preserveSelection) {

        var list = document.getElementById("vehicleList");

        var fragment = document.createDocumentFragment();

        var vehicles = availableVehicles();

        var previousVehicleId = selectedVehicle ? selectedVehicle.id : null;



        vehicles.forEach(function (vehicle) {

            var button = document.createElement("button");

            var image = vehicle.image ? document.createElement("img") : document.createElement("span");

            var details = document.createElement("span");

            var name = document.createElement("strong");

            var category = document.createElement("small");

            var price = document.createElement("b");



            button.type = "button";

            button.className = "hct-vehicle-option";

            button.dataset.vehicle = vehicle.id;

            button.setAttribute("aria-pressed", "false");

            if (vehicle.image) {

                image.src = vehicle.image;

                image.alt = "";

                image.loading = "lazy";

            } else {

                image.className = "hct-vehicle-placeholder";

                image.setAttribute("aria-hidden", "true");

                image.textContent = "A/B";

            }

            details.append(name, category);

            name.textContent = vehicle.displayName || vehicle.name;

            category.textContent = vehicle.seats

                ? vehicle.seats + " seats · " + vehicle.category

                : vehicle.category + (vehicle.acOptions && vehicle.acOptions.length === 0 ? " · AC options unconfirmed" : "");

            price.textContent = serviceType === "rental" ? "Select package" : "Fare by trip";

            button.append(image, details, price);

            button.addEventListener("click", function () {

                if (serviceType === "outstation" || serviceType === "rental") acTypeSelector.value = vehicle.acType || "";

                chooseVehicle(vehicle);

            });

            fragment.appendChild(button);

        });



        list.replaceChildren(fragment);

        selectedVehicle = null;

        document.getElementById("vehicleCount").textContent = vehicles.length + (vehicles.length === 1 ? " option" : " options");

        if (vehicles.length) {

            var preferredVehicle = vehicles.find(function (vehicle) {

                return vehicle.id === previousVehicleId;

            });

            if (preferredVehicle) {

                chooseVehicle(preferredVehicle);

            } else if (!preserveSelection) {

                chooseVehicle(vehicles[0]);

            } else {

                updateRentalPackages();

                updateFare();

                updateBookButton();

            }

        } else {

            updateRentalPackages();

            updateFare();

            updateBookButton();

        }

    }



    function renderAvailableCars() {

        var list = document.getElementById("availableCarsList");

        var vehicles = availableVehicles();

        var fragment = document.createDocumentFragment();



        vehicles.forEach(function (vehicle) {

            var card = document.createElement("article");

            var imageColumn = document.createElement("div");

            var image = vehicle.image ? document.createElement("img") : document.createElement("span");

            var arrival = document.createElement("small");

            var details = document.createElement("div");

            var category = document.createElement("h3");

            var name = document.createElement("p");

            var specs = document.createElement("ul");

            var acToggle = null;

            var fare = document.createElement("strong");

            var fareLabel = document.createElement("small");

            var booking = document.createElement("div");

            var action;

            var quote = fareFor(vehicle);



            card.className = "hct-available-car";

            card.dataset.vehicle = vehicle.id;

            card.setAttribute("role", "group");

            card.setAttribute("tabindex", "0");

            card.setAttribute("aria-label", "Select " + (vehicle.displayName || vehicle.name));

            card.addEventListener("click", function (event) {

                if (event.target.closest("button, a, input, select, textarea")) return;

                chooseVehicle(vehicle);

            });

            card.addEventListener("keydown", function (event) {

                if (event.target !== card || (event.key !== "Enter" && event.key !== " ")) return;

                event.preventDefault();

                chooseVehicle(vehicle);

            });

            imageColumn.className = "hct-available-car-image";

            if (vehicle.image) {

                image.src = vehicle.image;

                image.alt = vehicle.name;

                image.loading = "lazy";

                image.addEventListener("error", function () {

                    image.hidden = true;

                }, { once: true });

            } else {

                image.className = "hct-available-car-placeholder";

                image.setAttribute("aria-hidden", "true");

                image.textContent = vehicle.category;

            }

            arrival.className = "hct-available-car-arrival";

            arrival.textContent = vehicle.estimatedArrival || vehicle.eta || "";

            imageColumn.append(image, arrival);



            details.className = "hct-available-car-details";

            category.className = "hct-available-car-category";

            category.textContent = vehicle.displayName || vehicle.category;

            name.className = "hct-available-car-name";

            name.textContent = vehicle.displayName

                ? vehicle.category + (vehicle.seats ? " · " + vehicle.seats + " seats" : "")

                    + (vehicle.acOptions && vehicle.acOptions.length === 0 ? " · AC options unconfirmed" : "")

                : vehicle.name + (vehicle.seats ? " · " + vehicle.seats + " seats" : "");

            specs.className = "hct-available-car-specs";

            var specItems = [];

            if (quote && quote.acType) specItems.push(quote.acType === "ac" ? "A/C" : "Non-A/C");

            if (serviceType === "rental" && quote) {

                specItems.push(quote.rentalHours + (quote.rentalHours === 1 ? " hour" : " hours")

                    + " · " + quote.includedKm.toFixed(0) + " KM included");

            } else if (serviceType === "outstation" && quote && (quote.calculationMode === "per_km" || quote.calculationMode === "round_trip_per_km")) {

                specItems.push((quote.tripMode === "up_down" ? "Up & Down" : quote.tripMode === "one_way" ? "One Way" : "Drop") + " · " + quote.distanceKm.toFixed(1) + " km");

            } else if (serviceType === "outstation" && quote && quote.farePending) {

                specItems.push("Outstation fare pending confirmation");

            } else if (quote && quote.fixedRouteFare) {

                specItems.push("Fixed route fare for " + quote.distanceKm.toFixed(1) + " km");

            } else if (quote && quote.additionalKmRate > 0) {

                specItems.push(quote.distanceKm.toFixed(1) + " km · " + (tripType === "round-trip" ? "round trip" : "one way"));

            } else if (quote && quote.distanceKm > 0) {

                specItems.push(quote.distanceKm.toFixed(1) + " km · " + (tripType === "round-trip" ? "round trip" : "one way"));

            }

            specItems.push(vehicle.driverInfo || "Driver details unavailable");

            specItems.forEach(function (text) {

                var item = document.createElement("li");

                item.textContent = text;

                specs.appendChild(item);

            });

            details.append(category, name, specs);



            if (serviceType === "outstation" || serviceType === "local" || serviceType === "rental") {

                var vehicleIdForAc = vehicle.inventoryVehicleId || vehicle.id;

                var acOptions = pricing.vehicleAcOptions[vehicleIdForAc] || [];

                if (acOptions.length > 1) {

                    acToggle = document.createElement("div");

                    acToggle.className = "hct-available-car-ac-toggle";

                    acToggle.setAttribute("role", "group");

                    acToggle.setAttribute("aria-label", "Air conditioning option for " + vehicle.name);

                    acOptions.forEach(function (acType) {

                        var toggle = document.createElement("button");

                        toggle.type = "button";

                        toggle.className = "hct-available-car-ac-option";

                        toggle.classList.toggle("is-active", vehicle.acType === acType);

                        toggle.setAttribute("aria-pressed", String(vehicle.acType === acType));

                        toggle.textContent = acType === "ac" ? "A/C" : "Non-A/C";

                        toggle.addEventListener("click", function () {

                            selectedAcTypes[vehicleIdForAc] = acType;

                            vehicle.acType = acType;

                            acTypeSelector.value = acType;

                            chooseVehicle(vehicle);

                            renderAvailableCars();

                        });

                        acToggle.appendChild(toggle);

                    });

                }

            }



            fare.className = "hct-available-car-fare";

            fare.textContent = !quote || quote.farePending ? "Fare on request" : money(quote.totalFare);

            fareLabel.className = "hct-available-car-fare-label";

            fareLabel.textContent = quote && !quote.farePending ? "Estimated total fare" : "Fare pending confirmation";

            booking.className = "hct-available-car-booking";

            if (manualLocalConfirmationRequired()) {
                action = document.createElement("button");
                action.type = "button";
                action.textContent = "Select vehicle";
                action.addEventListener("click", function () {
                    chooseVehicle(vehicle);
                    refreshLocalRadiusNotice();
                });
            } else if (!quote || !quote.farePending) {

                action = document.createElement("button");

                action.type = "button";

                action.textContent = "Book a ride";

                action.addEventListener("click", function () {

                    if (serviceType === "outstation") acTypeSelector.value = vehicle.acType;

                    chooseVehicle(vehicle);

                    openCarDetails(vehicle);

                });

            } else {

                action = document.createElement("a");

                action.href = "tel:" + config.phoneNumber;

                action.textContent = "Call to Book";

            }

            action.className = "hct-available-book-button";

            booking.append(fare, fareLabel, action);

            if (acToggle) details.appendChild(acToggle);

            card.append(imageColumn, details, booking);

            fragment.appendChild(card);

        });



        list.replaceChildren(fragment);

        document.getElementById("availableCarsEmpty").hidden = vehicles.length > 0;

        list.hidden = vehicles.length === 0 || manualLocalConfirmationRequired();

    }



    function renderCarDetailsBreakdown(quote) {

        var rows = [];

        if (routeDetails) rows.push([serviceType === "outstation" ? "Total Km" : "Total distance", routeDetails.distanceKm.toFixed(2) + " KM"]);

        if (serviceType === "rental" && quote && quote.rentalHours) {

            rows.push(["Package", quote.includedKm + " KM · " + quote.rentalHours + " hours"]);

        } else if (quote && quote.fixedRouteFare) {

            rows.push(["Fixed route fare", money(quote.baseFare)]);

        } else if (quote && serviceType === "airport") {

            rows.push(["Fare distance", quote.distanceKm.toFixed(2) + " KM"]);

            if (!quote.farePending) {

                rows.push(["Distance charge", money(quote.additionalKmCharge)]);

            }

        } else if (quote && serviceType === "outstation" && quote.farePending) {

            rows.push(["Outstation mode", quote.tripMode === "up_down" ? "Up & Down" : quote.tripMode === "one_way" ? "One Way" : "Drop"]);

            rows.push(["Fare distance", quote.distanceKm.toFixed(2) + " KM"]);

            rows.push(["Fare", "Pending confirmation"]);

        } else if (quote && serviceType === "outstation") {

            rows.push(["Outstation mode", quote.tripMode === "up_down" ? "Up & Down" : quote.tripMode === "one_way" ? "One Way" : "Drop"]);

            rows.push(["Fare distance", quote.distanceKm.toFixed(2) + " KM"]);

            rows.push(["Package", quote.packageHours

                ? formatFareKm(quote.packageKmLimit) + "KM " + quote.packageHours + " Hrs"

                : (quote.includedKm > 0 ? formatFareKm(quote.includedKm) + " KM included" : "Per-Km rate")]);

            rows.push(["Base Fare", money(quote.baseFare)]);

            if (routeDetails) {

                rows.push(["Distance", routeDetails.outboundKm.toFixed(2) + " KM"]);

                if (tripType === "round-trip") {

                    rows.push(["Return Distance", routeDetails.returnKm.toFixed(2) + " KM"]);

                }

            }

            if (quote.calculationMode === "outstation_package") {

                var extraFareLabel = tripType === "round-trip" ? "Return Km Fare" : "Extra Km Fare";

                rows.push([extraFareLabel + " (" + formatFareKm(quote.additionalKm) + " km) * " + money(quote.additionalKmRate), money(quote.additionalKmCharge)]);

                if (quote.additionalHours > 0) {

                    rows.push(["Extra Hour Fare (" + quote.additionalHours + " × " + money(quote.additionalHourRate) + ")", money(quote.additionalHourCharge)]);

                }

                if (quote.nightCharge > 0) rows.push(["Night charge (10 PM–6 AM)", money(quote.nightCharge)]);

            } else if (quote.calculationMode === "base_plus_per_km") {

                rows.push([distanceChargeLabel(quote), money(quote.additionalKmCharge)]);

            } else {

                rows.push(["Distance charge (" + quote.distanceKm.toFixed(2) + " KM × " + money(quote.additionalKmRate) + ")", money(quote.additionalKmCharge)]);

            }

        } else if (quote && quote.calculationMode === "base_plus_per_km") {

            rows.push(["Outstation mode", quote.tripMode === "up_down" ? "Up & Down" : quote.tripMode === "one_way" ? "One Way" : "Drop"]);

            rows.push(["Fare distance", quote.distanceKm.toFixed(2) + " KM"]);

            rows.push(["Base fare", money(quote.baseFare)]);

            rows.push([distanceChargeLabel(quote), money(quote.additionalKmCharge)]);

        } else if (quote && (quote.calculationMode === "per_km" || quote.calculationMode === "round_trip_per_km")) {

            rows.push(["Outstation mode", quote.tripMode === "up_down" ? "Up & Down" : quote.tripMode === "one_way" ? "One Way" : "Drop"]);

            rows.push(["Fare distance", quote.distanceKm.toFixed(2) + " KM"]);

            rows.push(["Distance charge", money(quote.additionalKmCharge)]);

        } else if (quote && serviceType === "airport") {

            rows.push(["Fare distance", quote.distanceKm.toFixed(2) + " KM"]);

            rows.push(["Rate", money(quote.additionalKmRate) + " / KM"]);

            rows.push(["Distance charge", money(quote.additionalKmCharge)]);

        } else if (quote) {

            rows.push(["Base fare", money(quote.baseFare)]);

            if (serviceType === "outstation") {

                rows.push(["Fare distance", quote.distanceKm.toFixed(2) + " KM"]);

            }

            rows.push([distanceChargeLabel(quote), money(quote.additionalKmCharge)]);

            if (serviceType === "local" && quote.oneWayFare > 0) {

                rows.push(["One Way Fare", money(quote.oneWayFare)]);

            }

        } else {

            rows.push(["Fare estimate", "Confirmed by our team"]);

        }



        if (tripType === "round-trip" && routeDetails && serviceType !== "outstation" && serviceType !== "local") {

            rows.push(["Outbound distance", routeDetails.outboundKm.toFixed(2) + " KM"]);

            rows.push(["Return distance", routeDetails.returnKm.toFixed(2) + " KM"]);

        }

        if (routeDetails) rows.push(["Estimated travel time", formatDuration(routeDetails.durationMinutes)]);

        if (quote && quote.farePending) rows.push(["Fare status", "Pending confirmation"]);

        rows.push(["Total fare", !quote || quote.farePending ? "Fare on request" : money(quote.totalFare)]);



        var list = document.getElementById("carDetailsFareRows");

        var fragment = document.createDocumentFragment();

        rows.forEach(function (row, index) {

            var item = document.createElement("div");

            var label = document.createElement("span");

            var value = document.createElement(index === rows.length - 1 ? "strong" : "b");

            item.className = index === rows.length - 1 ? "hct-car-fare-total" : "";

            label.textContent = row[0];

            value.textContent = row[1];

            item.append(label, value);

            fragment.appendChild(item);

        });

        list.replaceChildren(fragment);

        document.getElementById("carDetailsFareNote").textContent = quote && quote.confirmationNotes && quote.confirmationNotes.length

            ? quote.confirmationNotes.join(" ")

            : "Fare is an estimate. Our team confirms the final amount.";

    }



    function updateCarDetails() {

        if (!selectedVehicle) return;

        var image = document.getElementById("carDetailsImage");

        image.src = selectedVehicle.image || "assets/images/homepage1/fleet/swift-dzire.png";

        image.alt = selectedVehicle.name;

        document.getElementById("carDetailsTitle").textContent = selectedVehicle.displayName || selectedVehicle.name;

        document.getElementById("carDetailsAc").textContent = selectedVehicle.acType

            ? (selectedVehicle.acType === "ac" ? "A/C" : "Non A/C")

            : "AC option unconfirmed";

        document.getElementById("carDetailsSeats").textContent = selectedVehicle.seats

            ? selectedVehicle.seats + " Seats"

            : "Vehicle";

        var duration = routeDetails ? formatDuration(routeDetails.durationMinutes) + " Trip" : "Time on request";

        document.getElementById("carDetailsDuration").textContent = duration;

        document.getElementById("carDetailsDurationNote").textContent = routeDetails ? duration.toLowerCase() : "";

        document.getElementById("carDetailsPassengers").value = passengers.value;

        var quote = fareFor(selectedVehicle);

        var fare = !quote || quote.farePending ? "Fare on request" : money(quote.totalFare);

        document.getElementById("carDetailsFare").textContent = fare;

        document.getElementById("carDetailsFooterFare").textContent = fare;

        renderCarDetailsBreakdown(quote);

    }



    function updatePassengerOptions(vehicle) {

        var maximumPassengers = vehicle && vehicle.seats ? Number(vehicle.seats) : 6;

        var passengerSelects = [passengers, document.getElementById("carDetailsPassengers")];

        passengerSelects.forEach(function (select) {

            var currentValue = Number(select.value) || 1;

            select.replaceChildren();

            for (var count = 1; count <= maximumPassengers; count += 1) {

                var option = document.createElement("option");

                option.value = String(count);

                option.textContent = count + (count === 1 ? " passenger" : " passengers");

                select.appendChild(option);

            }

            select.value = String(vehicle && vehicle.seats ? maximumPassengers : Math.min(currentValue, maximumPassengers));

        });

        updateBookButton();

    }



    function openCarDetails(vehicle) {
        if (manualLocalConfirmationRequired()) {
            chooseVehicle(vehicle);
            refreshLocalRadiusNotice();
            document.getElementById("localServiceRadiusNotice").scrollIntoView({ behavior: "smooth", block: "center" });
            return;
        }

        if (!tripIsValid(true)) {

            if (serviceType === "rental" && selectedVehicle && !rentalHoursSelector.value) {

                rentalHoursSelector.focus();

                rentalHoursSelector.scrollIntoView({ behavior: "smooth", block: "center" });

            }

            return;

        }

        chooseVehicle(vehicle);

        updateCarDetails();

        carDetailsDialog.showModal();

    }



    function chooseVehicle(vehicle) {

        selectedVehicle = vehicle;

        if (serviceType === "rental" && vehicle.acType) {

            selectedAcTypes[vehicle.inventoryVehicleId || vehicle.id] = vehicle.acType;

        }

        acTypeSelector.value = vehicle.acType || "";

        updatePassengerOptions(vehicle);

        updateRentalPackages();

        document.getElementById("vehicleList").querySelectorAll(".hct-vehicle-option").forEach(function (item) {

            var isSelected = item.dataset.vehicle === vehicle.id;

            item.classList.toggle("is-selected", isSelected);

            item.setAttribute("aria-pressed", String(isSelected));

        });

        document.getElementById("availableCarsList").querySelectorAll(".hct-available-car").forEach(function (item) {

            item.classList.toggle("is-selected", item.dataset.vehicle === vehicle.id);

        });

        updateFare();

        updateBookButton();

    }



    function updateRentalPackages() {

        var field = document.getElementById("rentalHoursField");

        var selector = rentalHoursSelector;

        var current = selector.value;

        selector.replaceChildren();

        var placeholder = document.createElement("option");

        placeholder.value = "";

        placeholder.textContent = "Select hours";

        selector.appendChild(placeholder);



        var selectedOption = selectedVehicle && selectedVehicle.rentalOption;

        var rentalOption = pricing && pricing.rental.priceOptions.find(function (item) {

            return item.id === selectedOption;

        });

        if (rentalOption) {

            rentalOption.packages.forEach(function (item) {

                var option = document.createElement("option");

                option.value = item.hours;

                option.dataset.value = String(item.hours);

                option.textContent = rentalPackageLabel(item);

                selector.appendChild(option);

            });

        }

        selector.value = Array.prototype.some.call(selector.options, function (option) {

            return option.value === current;

        }) ? current : "";

        field.hidden = serviceType !== "rental";

        selector.required = serviceType === "rental";

    }



    function rentalPackageLabel(packageDetails) {

        var hourNames = [

            "", "One", "Two", "Three", "Four", "Five", "Six",

            "Seven", "Eight", "Nine", "Ten", "Eleven", "Twelve"

        ];

        var hour = Number(packageDetails.hours);

        var hourName = hourNames[hour] || String(hour);

        var packageWord = hour === 11 ? "package" : "Package";

        return hourName + " Hour " + packageWord + "(" + packageDetails.includedKm + " kms)";

    }



    function updateFare() {

        var quote = selectedVehicle ? fareFor(selectedVehicle) : null;

        var fareValue = document.getElementById("fareValue");

        fareValue.textContent = !quote || quote.farePending ? "₹--" : money(quote.totalFare);

        fareValue.classList.remove("is-updating");

        void fareValue.offsetWidth;

        fareValue.classList.add("is-updating");

        var fareNote = document.querySelector(".hct-fare-note");

        if (serviceType === "rental") {

            if (selectedVehicle && rentalHoursSelector.value) {

                var rentalVehicleName = selectedVehicle.displayName || selectedVehicle.name;

                var rentalAcLabel = selectedVehicle.acType === "non_ac" ? "Non-A/C" : "A/C";

                var rentalIncludedKm = quote && quote.includedKm ? quote.includedKm : "";

                fareNote.textContent = rentalVehicleName + " · " + rentalHoursSelector.value

                    + (Number(rentalHoursSelector.value) === 1 ? " hour" : " hours")

                    + " · " + rentalAcLabel

                    + (rentalIncludedKm ? " · " + rentalIncludedKm + " KM included" : "");

            } else {

                fareNote.textContent = "Choose a rental package to see the fare.";

            }

        } else {

            fareNote.textContent = "Final fare confirmed by our team";

        }

        document.getElementById("fareDistance").textContent = routeDetails ? routeDetails.distanceKm.toFixed(1) + " KM" : "Distance pending";

        document.getElementById("fareDuration").textContent = routeDetails ? formatDuration(routeDetails.durationMinutes) : "Time pending";

        document.querySelectorAll(".hct-vehicle-option").forEach(function (button) {

            var vehicle = availableVehicles().find(function (item) { return item.id === button.dataset.vehicle; });

            var price = button.querySelector("b");

            var estimate = fareFor(vehicle);

            price.textContent = !estimate || estimate.farePending ? (serviceType === "rental" ? "Select package" : "Estimate pending") : money(estimate.totalFare) + " est.";

        });

        document.querySelectorAll(".hct-available-car").forEach(function (card) {

            var vehicle = availableVehicles().find(function (item) { return item.id === card.dataset.vehicle; });

            if (!vehicle) return;

            var estimate = fareFor(vehicle);

            card.querySelector(".hct-available-car-fare").textContent = !estimate || estimate.farePending

                ? "Fare on request"

                : money(estimate.totalFare);

            card.querySelector(".hct-available-car-fare-label").textContent = estimate && !estimate.farePending

                ? "Estimated total fare"

                : "Confirmed by our team";

        });

        if (pricing && serviceType === "airport") {

            document.getElementById("formMessage").textContent = "Airport fare is calculated for the round-trip distance at the vehicle's per-kilometre rate.";

        }

        if (carDetailsDialog.open) updateCarDetails();
        refreshLocalRadiusNotice();

    }



    function tripIsValid(showMessage) {

        var message = "";

        var departure = pickupDate.value && pickupTime.value ? new Date(pickupDate.value + "T" + pickupTime.value) : null;

        var now = new Date();



        if (!pickup.value.trim()) message = "Enter a pickup location.";

        else if (serviceType !== "rental" && !drop.value.trim()) message = "Enter a destination.";

        else if (serviceType !== "rental" && pickup.value.trim().toLowerCase() === drop.value.trim().toLowerCase()) message = "Pickup and destination must be different.";

        else if (!pickupDate.value || !pickupTime.value) message = "Choose a journey date and time.";

        else if (bookingMode !== "now" && departure <= now) message = "Journey date and time must be in the future.";

        else if (serviceType === "rental" && selectedVehicle && !rentalHoursSelector.value) message = "Choose a rental package.";

        else if (selectedVehicle && selectedVehicle.seats && Number(passengers.value) > selectedVehicle.seats) message = "This vehicle does not have enough seats for the selected passengers.";

        else if (detectedServiceType() && detectedServiceType() !== serviceType) {

            message = "The selected locations indicate " + detectedServiceType() + ". Please use the detected trip type.";

        }

        if (showMessage) {

            document.getElementById("formMessage").textContent = message;

        }

        return !message;

    }



    function updateBookButton() {

        document.getElementById("searchAvailableCars").disabled = isSearchingCars || !pricing || !tripIsValid(false);

    }



    function clearRouteState() {

        routeDetails = null;

        window.HCTMaps.clearRoute();

        document.getElementById("distanceValue").textContent = "-- KM";

        document.getElementById("durationValue").textContent = "--";

        updateFare();

    }



    function setBookingMode(nextMode, notify) {

        bookingMode = nextMode;

        var isImmediate = bookingMode === "now";

        document.querySelectorAll(".hct-booking-mode-option").forEach(function (button) {

            var active = button.dataset.bookingMode === bookingMode;

            button.classList.toggle("is-active", active);

            button.setAttribute("aria-pressed", String(active));

        });



        pickupDate.readOnly = isImmediate;

        pickupTime.disabled = isImmediate;

        pickupTime.required = !isImmediate;

        if (pickupDate._flatpickr) pickupDate._flatpickr.set("clickOpens", !isImmediate);



        if (isImmediate) {

            updateImmediateDeparture(notify);

        } else {

            pickupDate.readOnly = false;

            var earliest = pickupDate.value === localDateValue(new Date()) ? new Date() : null;

            populateTimeOptions(pickupTime, pickupDate.value, earliest, pickupTime.value);

        }



        if (notify) {

            document.getElementById("formMessage").textContent = isImmediate

                ? "Book Now selected. Your departure will be set to the current time when the request is saved."

                : "Book Later selected. Choose a future journey date and time.";

            updateBookButton();

        }

    }



    function setTripType(nextType, preserveRoute) {

        tripType = nextType;

        if (serviceType === "outstation") {

            if (nextType === "round-trip") outstationMode = "up_down";

            else if (outstationMode === "up_down") outstationMode = "only_drop";

        }

        if (selectedVehicle) {

            var selectedVehicleId = selectedVehicle.inventoryVehicleId || selectedVehicle.id;

            var acOptions = pricing.vehicleAcOptions[selectedVehicleId] || [];

            selectedVehicle.acType = acOptions.indexOf(selectedAcTypes[selectedVehicleId]) !== -1

                ? selectedAcTypes[selectedVehicleId]

                : selectedVehicle.acType || (acOptions.indexOf("ac") !== -1 ? "ac" : acOptions[0] || "");

            acTypeSelector.value = selectedVehicle.acType;

        }

        oneWaySelector.classList.toggle("is-active", serviceType === "outstation" ? outstationMode === "one_way" : tripType === "one-way");

        oneWaySelector.setAttribute("aria-pressed", String(serviceType === "outstation" ? outstationMode === "one_way" : tripType === "one-way"));

        dropSelector.classList.toggle("is-active", serviceType === "outstation" && outstationMode === "only_drop");

        dropSelector.setAttribute("aria-pressed", String(serviceType === "outstation" && outstationMode === "only_drop"));

        roundTripSelector.classList.toggle("is-active", tripType === "round-trip");

        roundTripSelector.setAttribute("aria-pressed", String(tripType === "round-trip"));

        if (routeDetails) {

            routeDetails.returnKm = tripType === "round-trip" ? routeDetails.outboundKm : 0;

            routeDetails.distanceKm = routeDetails.outboundKm + routeDetails.returnKm;

            routeDetails.durationMinutes = routeDetails.outboundDurationMinutes * (tripType === "round-trip" ? 2 : 1);

            document.getElementById("distanceValue").textContent = routeDetails.distanceKm.toFixed(1) + " KM";

            document.getElementById("durationValue").textContent = formatDuration(routeDetails.durationMinutes);

            document.getElementById("formMessage").textContent = (serviceType === "outstation" ? (outstationMode === "up_down" ? "Round Trip" : outstationMode === "only_drop" ? "Drop" : "One Way") : (tripType === "round-trip" ? "Round Trip" : "One Way"))

                + " selected · " + routeDetails.distanceKm.toFixed(1) + " km route"

                + (serviceType === "outstation" && tripType === "one-way"

                    ? " · fare distance " + (routeDetails.outboundKm * (outstationMode === "only_drop" ? 2 : 1)).toFixed(1) + " km (" + (outstationMode === "only_drop" ? "Only Drop" : "One Way") + " pricing)"

                    : "")

                + " · estimated fare updated.";

            updateFare();

            if (!document.getElementById("availableCarsPanel").hidden) renderAvailableCars();

        } else if (!preserveRoute) {

            document.getElementById("availableCarsPanel").hidden = true;

        }

        document.getElementById("tripTypeValue").textContent = serviceType === "outstation"

            ? (outstationMode === "up_down" ? "Round trip" : outstationMode === "only_drop" ? "Drop" : "One way")

            : (tripType === "round-trip" ? "Round trip" : "One way");

        updateBookButton();

    }



    function calculateRoute() {
        if (!tripIsValid(true)) return Promise.resolve(null);
        localPickupDistanceKm = null;
        localRadiusRequiresManual = false;
        localRadiusCheckFailed = false;
        refreshLocalRadiusNotice();
        var radiusSettings = localTripSettings();
        var shouldCheckLocalRadius = serviceType === 'local' && radiusSettings.radiusEnabled !== false && radiusSettings.radiusEnabled !== 0;
        var branchDistancePromise = Promise.resolve(null);
        if (shouldCheckLocalRadius) {
            branchDistancePromise = window.HCTMaps.measureDistance(
                { lat: Number(radiusSettings.latitude), lng: Number(radiusSettings.longitude) },
                pickup.value.trim()
            ).then(function (distanceKm) {
                return { distanceKm: distanceKm };
            }).catch(function () {
                return { failed: true };
            });
        }



        var resultsPanel = document.getElementById("availableCarsPanel");

        var resultsList = document.getElementById("availableCarsList");

        document.getElementById("availableCarsLoading").hidden = false;

        document.getElementById("availableCarsError").hidden = true;

        document.getElementById("availableCarsEmpty").hidden = true;

        resultsList.hidden = true;

        resultsPanel.hidden = false;

        document.getElementById("routeFrom").textContent = pickup.value.trim();

        document.getElementById("routeTo").textContent = serviceType === "rental" ? "Rental destination" : drop.value.trim();

        document.getElementById("formMessage").textContent = serviceType === "rental"

            ? "Loading available rental packages…"

            : "Calculating the driving route…";

        document.getElementById("mapError").hidden = true;



        if (serviceType === "rental") {

            routeDetails = null;

            document.getElementById("distanceValue").textContent = "Package based";

            document.getElementById("durationValue").textContent = "Package based";

            updateFare();

            updateBookButton();

            var rentalVehicles = availableVehicles();

            if (rentalVehicles.length) chooseVehicle(rentalVehicles[0]);

            renderAvailableCars();

            document.getElementById("availableCarsLoading").hidden = true;

            document.getElementById("formMessage").textContent = rentalVehicles.length

                ? "Choose a rental package and vehicle to continue."

                : "No rental options are available. Please contact our team.";

            resultsPanel.scrollIntoView({ behavior: "smooth", block: "start" });

            return Promise.resolve(null);

        }



        return Promise.resolve().then(function () {

            return Promise.all([
                window.HCTMaps.calculateTrip(pickup.value.trim(), drop.value.trim(), tripType === "round-trip"),
                branchDistancePromise
            ]).then(function (results) {
                return { route: results[0], branch: results[1] };
            });

        }).then(function (details) {

            var branchDistanceResult = details.branch;
            details = details.route;
            routeDetails = details;

            var hasAirportLocation = (locationDetails.pickup && locationDetails.pickup.isAirport) ||

                (locationDetails.destination && locationDetails.destination.isAirport);

            var routeServiceType = details.outboundKm > outstationDistanceThresholdKm ? "outstation" : "local";

            var switchedServiceType = !hasAirportLocation && serviceType !== routeServiceType &&

                setServiceType(routeServiceType, true, true);

            details.outboundDurationMinutes = details.outboundDurationMinutes || details.durationMinutes;

            details.returnKm = tripType === "round-trip" ? details.outboundKm : 0;

            details.distanceKm = details.outboundKm + details.returnKm;

            details.durationMinutes = details.outboundDurationMinutes * (tripType === "round-trip" ? 2 : 1);

            if (serviceType === "local" && shouldCheckLocalRadius) {
                if (branchDistanceResult && Number.isFinite(Number(branchDistanceResult.distanceKm))) {
                    localPickupDistanceKm = Number(branchDistanceResult.distanceKm);
                    localRadiusRequiresManual = localPickupDistanceKm > Number(radiusSettings.maxRadiusKm || 6);
                } else {
                    localRadiusCheckFailed = true;
                }
            }
            document.getElementById("distanceValue").textContent = details.distanceKm.toFixed(1) + " KM";

            document.getElementById("durationValue").textContent = formatDuration(details.durationMinutes);

            document.getElementById("formMessage").textContent = tripType === "round-trip"

                ? "Outbound: " + details.outboundKm.toFixed(1) + " km · Return: " + details.returnKm.toFixed(1) + " km · Estimated total " + details.distanceKm.toFixed(1) + " km."

                : "Driving route calculated. Review the fare breakdown to see your estimate.";

            updateFare();

            updateBookButton();

            var vehicles = availableVehicles();

            if (vehicles.length) chooseVehicle(vehicles[0]);

            renderAvailableCars();

            document.getElementById("availableCarsLoading").hidden = true;

            document.getElementById("formMessage").textContent = vehicles.length

                ? (serviceType === "outstation" && tripType === "one-way"

                    ? "One Way route: " + details.outboundKm.toFixed(1) + " km · Fare distance (Only Drop pricing): "

                        + (details.outboundKm * 2).toFixed(1) + " km. Choose a vehicle below to continue."

                    : switchedServiceType

                    ? (routeServiceType === "outstation"

                        ? "Driving distance exceeds " + outstationDistanceThresholdKm + " km, so this trip was switched to Outstation."

                        : "Driving distance is " + outstationDistanceThresholdKm + " km or less, so this trip was switched to Local Trip.") +

                        " Choose a vehicle below to continue."

                    : "Choose a vehicle below to continue with your booking.")

                : "No vehicle options are available for this trip. Please try another route or service.";

            resultsPanel.scrollIntoView({ behavior: "smooth", block: "start" });

            return details;

        }).catch(function (error) {

            document.getElementById("availableCarsLoading").hidden = true;

            if (shouldCheckLocalRadius && serviceType === "local") {
                localRadiusCheckFailed = true;
                refreshLocalRadiusNotice();
            }
            document.getElementById("availableCarsError").hidden = false;

            document.getElementById("availableCarsErrorMessage").textContent = error.message || "Vehicle options could not be loaded.";

            resultsPanel.hidden = false;

            var mapError = document.getElementById("mapError");

            mapError.hidden = false;

            mapError.textContent = error.message;

            document.getElementById("formMessage").textContent = "Route unavailable. You can still request a booking and ask our team to confirm the fare.";

            clearRouteState();

            resultsPanel.scrollIntoView({ behavior: "smooth", block: "start" });

            return null;

        });

    }



    function summaryText(quote) {

        var trip = selectedTrip();

        quote = quote || (selectedVehicle ? fareFor(selectedVehicle) : null);

        var lines = [

            ({ local: "Local Trip", outstation: "Outstation", airport: "Airport", rental: "Rental" }[trip.serviceType]) + " · " + (trip.tripType === "round-trip" ? "Round trip" : "One way") + " · " + trip.passengers + " passenger(s)",

            "Booking: " + (trip.bookingMode === "now" ? "Immediate request" : "Scheduled for later"),

            "From: " + trip.pickup,

            "To: " + trip.destination,

            "Departure: " + formatBookingDateTime(trip.departureDate, trip.departureTime),

            "Vehicle: " + (quote ? quote.vehicleName : selectedVehicle.name),

            "Route distance: " + (routeDetails ? routeDetails.distanceKm.toFixed(1) + " km" : "To be confirmed"),

            "Estimated fare: " + (!quote || quote.farePending ? "To be confirmed" : money(quote.totalFare))

        ];

        if (quote && !quote.farePending && Math.abs(quote.routeDistanceKm - quote.distanceKm) > 0.001) {

            lines.push("Fare distance: " + quote.distanceKm.toFixed(2) + " km");

        }

        if (trip.acType) lines.push("AC type: " + (trip.acType === "ac" ? "AC" : "Non-AC"));

        if (trip.serviceType === "outstation") lines.push("Outstation mode: " + (trip.tripMode === "up_down" ? "Up & Down" : trip.tripMode === "one_way" ? "One Way" : "Drop"));

        if (trip.serviceType === "rental") {

            lines.push("Rental package: " + trip.rentalHours + " hour(s)");

            if (quote && !quote.farePending) lines.push("Included kilometres: " + quote.includedKm.toFixed(2) + " KM");

        }

        if (trip.tripType === "round-trip") lines.splice(4, 0, "Return schedule: To be confirmed");

        if (quote && !quote.farePending && quote.calculationMode === "base_plus_per_km") {

            lines.push("Additional kilometres: " + quote.additionalKm.toFixed(2) + " km");

            lines.push("Additional KM charge: " + money(quote.additionalKmCharge));

        } else if (quote && !quote.farePending && (quote.calculationMode === "per_km" || quote.calculationMode === "round_trip_per_km")) {

            lines.push("Distance charge: " + money(quote.additionalKmCharge));

        } else if (quote && !quote.farePending && serviceType !== "rental") {

            if (quote.fixedRouteFare) {

                lines.push("Fixed route fare: " + money(quote.baseFare));

            } else {

                if (serviceType !== "airport") lines.push("Included kilometres: " + quote.includedKm.toFixed(2) + " KM");

                lines.push("Additional kilometres: " + quote.additionalKm.toFixed(2) + " KM");

                if (serviceType !== "airport") lines.push("Base/package fare: " + money(quote.baseFare));

                if (serviceType === "airport") lines.push("Rate: " + money(quote.additionalKmRate) + " / KM");

                lines.push("Additional KM charge: " + money(quote.additionalKmCharge));

                if (quote.additionalHourCharge > 0) lines.push("Additional hour charge: " + money(quote.additionalHourCharge));

                if (quote.nightCharge > 0) lines.push("Night charge (10 PM–6 AM): " + money(quote.nightCharge));

            }

        }

        if (quote && quote.confirmationNotes) lines = lines.concat(quote.confirmationNotes);

        return lines.join("\n");

    }



    function customerIsValid() {

        var customer = window.HCT_AUTH && window.HCT_AUTH.user;

        var customerName = document.getElementById("customerName").value.trim();

        var customerMobile = normalizeMobileNumber(document.getElementById("customerMobile").value);

        var error = "";



        if (!customer && customerName.length < 2) error = "Enter your name to continue.";

        else if (!customer && !/^\+[1-9][0-9]{6,14}$/.test(customerMobile)) error = "Enter a valid mobile number with its country code, for example +91 9876543210.";

        document.getElementById("customerError").textContent = error;

        return !error;

    }



    function normalizeMobileNumber(value) {

        var mobile = String(value || "").trim().replace(/[\s()-]/g, "");

        if (/^\d{10}$/.test(mobile)) return "+91" + mobile;

        if (/^91\d{10}$/.test(mobile)) return "+" + mobile;

        return mobile;

    }



    function bookingPayload() {

        var trip = selectedTrip();

        var authenticatedCustomer = window.HCT_AUTH && window.HCT_AUTH.user;

        return {

            customer: {

                name: authenticatedCustomer ? authenticatedCustomer.name : document.getElementById("customerName").value.trim(),

                mobile: authenticatedCustomer ? authenticatedCustomer.mobile : normalizeMobileNumber(document.getElementById("customerMobile").value),

                email: "",

                whatsapp: "",

                notes: ""

            },

            trip: trip,

            booking: {

                type: serviceType,

                vehicleId: selectedVehicle.inventoryVehicleId || selectedVehicle.id,

                acType: selectedVehicle.acType || "",

                rentalOption: serviceType === "rental" ? selectedVehicle.rentalOption : "",

                rentalHours: serviceType === "rental" ? Number(rentalHoursSelector.value) : null,

                },

            route: routeDetails,

            confirm: true

        };

    }



    function openWhatsApp(payload, quote, targetWindow, bookingId, customer) {

        var trip = payload.trip;

        customer = customer || payload.customer;

        var serviceNames = { local: "Local Trip", outstation: "Outstation", airport: "Airport", rental: "Rental" };

        var text = [

            "New Hanuman Call Taxi booking request",

            bookingId && bookingId !== "Guest WhatsApp request (not saved)" ? "Booking ID: " + bookingId : "Guest request (not saved; sent through WhatsApp)",

            "Name: " + customer.name,

            "Mobile: " + customer.mobile,

            "WhatsApp: " + (payload.customer.whatsapp || "Not provided"),

            "Email: " + (payload.customer.email || "Not provided"),

            "Service: " + serviceNames[trip.serviceType],

            "Trip: " + (trip.tripType === "round-trip" ? "Round trip" : "One way"),

            "Booking: " + (trip.bookingMode === "now" ? "Immediate request" : "Scheduled for later"),

            "From: " + trip.pickup,

            "To: " + trip.destination,

            "Departure: " + formatBookingDateTime(trip.departureDate, trip.departureTime),

            trip.tripType === "round-trip" ? "Return schedule: To be confirmed" : "",

            "Passengers: " + trip.passengers,

            "Vehicle: " + (quote ? quote.vehicleName : selectedVehicle.name),

            trip.acType ? "AC type: " + (trip.acType === "ac" ? "AC" : "Non-AC") : "",

            trip.serviceType === "outstation" ? "Outstation mode: " + (trip.tripMode === "up_down" ? "Up & Down" : trip.tripMode === "one_way" ? "One Way" : "Drop") : "",

            quote && quote.nightCharge > 0 ? "Night charge (10 PM–6 AM): " + money(quote.nightCharge) : "",

            trip.serviceType === "rental" ? "Rental package: " + trip.rentalHours + " hour(s)" : "",

            "Route distance: " + (routeDetails ? routeDetails.distanceKm.toFixed(1) + " km" : "Please confirm"),

            "Estimated fare: " + (!quote || quote.farePending ? "Please confirm" : money(quote.totalFare)),

            quote && !quote.farePending && Math.abs(quote.routeDistanceKm - quote.distanceKm) > 0.001 ? "Fare distance: " + quote.distanceKm.toFixed(2) + " km" : "",

            quote && !quote.farePending && quote.fixedRouteFare ? "Fixed route fare: " + money(quote.baseFare) : "",

            quote && !quote.farePending && quote.calculationMode === "base_plus_per_km" ? "Additional kilometres: " + quote.additionalKm.toFixed(2) + " KM" : "",

            quote && !quote.farePending && quote.calculationMode === "base_plus_per_km" ? "Additional KM rate: " + additionalKmRateLabel(quote) : "",

            quote && !quote.farePending && quote.calculationMode === "base_plus_per_km" ? "Additional KM charge: " + money(quote.additionalKmCharge) : "",

            quote && !quote.farePending && (quote.calculationMode === "per_km" || quote.calculationMode === "round_trip_per_km") ? "Rate: " + money(quote.additionalKmRate) + " / KM" : "",

            quote && !quote.farePending && (quote.calculationMode === "per_km" || quote.calculationMode === "round_trip_per_km") ? "Distance charge: " + money(quote.additionalKmCharge) : "",

            quote && !quote.farePending && !quote.fixedRouteFare && quote.calculationMode !== "per_km" && quote.calculationMode !== "round_trip_per_km" && quote.calculationMode !== "base_plus_per_km" && trip.serviceType !== "rental" && trip.serviceType !== "airport" ? "Included kilometres: " + quote.includedKm.toFixed(2) + " KM" : "",

            quote && !quote.farePending && !quote.fixedRouteFare && quote.calculationMode !== "per_km" && quote.calculationMode !== "round_trip_per_km" && quote.calculationMode !== "base_plus_per_km" && trip.serviceType !== "rental" ? "Additional kilometres: " + quote.additionalKm.toFixed(2) + " KM" : "",

            quote && !quote.farePending && !quote.fixedRouteFare && trip.serviceType === "rental" ? "Rental package fare: " + money(quote.baseFare) : "",

            quote && !quote.farePending && trip.serviceType === "rental" ? "Included kilometres: " + quote.includedKm.toFixed(2) + " KM" : "",

            quote && !quote.farePending && !quote.fixedRouteFare && trip.serviceType !== "rental" && trip.serviceType !== "airport" && quote.calculationMode !== "per_km" && quote.calculationMode !== "round_trip_per_km" && quote.calculationMode !== "base_plus_per_km" ? "Base/package fare: " + money(quote.baseFare) : "",

            quote && !quote.farePending && trip.serviceType === "airport" ? "Rate: " + money(quote.additionalKmRate) + " / KM" : "",

            quote && !quote.farePending && !quote.fixedRouteFare && quote.calculationMode !== "per_km" && quote.calculationMode !== "round_trip_per_km" && quote.calculationMode !== "base_plus_per_km" && trip.serviceType !== "rental" ? "Additional KM charge: " + money(quote.additionalKmCharge) : "",

            quote && quote.confirmationNotes ? quote.confirmationNotes.join("\n") : "",

            "Request: " + (payload.customer.notes || "None")

        ].filter(Boolean).join("\n");

        var url = "https://wa.me/" + config.whatsappNumber + "?text=" + encodeURIComponent(text);

        if (targetWindow) {

            targetWindow.opener = null;

            targetWindow.location.href = url;

        } else {

            window.open(url, "_blank", "noopener");

        }

    }



    function setSubmitting(submitting) {

        isSubmitting = submitting;

        var button = document.getElementById("submitBooking");

        button.disabled = submitting;

        button.textContent = submitting ? "OPENING WHATSAPP…" : "SEND BOOKING TO WHATSAPP →";

    }



    function bookingReceiptRows(payload, quote) {

        var trip = payload.trip;

        var route = payload.route;

        var rows = [

            { section: "CUSTOMER DETAILS" },

            { label: "Name", value: payload.customer.name },

            { label: "Mobile", value: payload.customer.mobile },

            { section: "JOURNEY DETAILS" },

            { label: "Service", value: ({ local: "Local Trip", outstation: "Outstation", airport: "Airport", rental: "Rental" }[trip.serviceType] || trip.serviceType) },

            { label: "Trip", value: trip.tripType === "round-trip" ? "Round Trip" : "One Way" },

            { label: "From", value: trip.pickup },

            { label: "To", value: trip.destination },

            { label: "Departure", value: formatBookingDateTime(trip.departureDate, trip.departureTime) },

            { label: "Passengers", value: String(trip.passengers) },

            { label: "Vehicle", value: quote ? quote.vehicleName : "To be confirmed" }

        ];

        if (trip.acType) rows.push({ label: "AC type", value: trip.acType === "ac" ? "AC" : "Non-AC" });

        if (trip.tripType === "round-trip") rows.push({ label: "Return schedule", value: "To be confirmed" });

        rows.push({ section: "DISTANCE & FARE" });

        rows.push({ label: "Route distance", value: Number(route.distanceKm || route.outboundKm || 0).toFixed(1) + " km" });

        if (quote && !quote.farePending && Math.abs(quote.routeDistanceKm - quote.distanceKm) > 0.001) {

            rows.push({ label: "Fare distance", value: quote.distanceKm.toFixed(2) + " km" });

        }

        if (quote && quote.nightCharge > 0) rows.push({ label: "Night charge (10 PM–6 AM)", value: money(quote.nightCharge) });

        rows.push({ label: "Estimated fare", value: !quote || quote.farePending ? "To be confirmed" : money(quote.totalFare), fare: true });

        return rows;

    }



    function receiptCanvas(payload, quote, bookingId) {

        return new Promise(function (resolve, reject) {

            var measureCanvas = document.createElement("canvas");

            var measureContext = measureCanvas.getContext("2d");

            if (!measureContext) {

                reject(new Error("Receipt image could not be prepared."));

                return;

            }

            var width = 1200;

            var margin = 92;

            var contentWidth = width - margin * 2;

            var rows = bookingReceiptRows(payload, quote);

            var height = 0;

            measureContext.font = "30px Arial, sans-serif";

            rows.forEach(function (row) {

                if (row.section) {

                    height += 63;

                    return;

                }

                var text = String(row.value);

                var words = text.split(/\s+/);

                var lines = [];

                var line = "";

                words.forEach(function (word) {

                    var candidate = line ? line + " " + word : word;

                    if (line && measureContext.measureText(candidate).width > contentWidth - 300) {

                        lines.push(line);

                        line = word;

                    } else {

                        line = candidate;

                    }

                });

                if (line) lines.push(line);

                row.lines = lines;

                row.height = Math.max(61, lines.length * 38 + 22);

                height += row.height;

            });

            var canvasHeight = height + 485;

            var canvas = document.createElement("canvas");

            canvas.width = width;

            canvas.height = canvasHeight;

            var context = canvas.getContext("2d");

            if (!context) {

                reject(new Error("Receipt image could not be prepared."));

                return;

            }

            context.fillStyle = "#FFFFFF";

            context.fillRect(0, 0, width, canvasHeight);

            var y = 52;

            var mark = new Image();

            mark.onload = function () {

                context.drawImage(mark, (width - 72) / 2, y, 72, 72);

                y += 102;

                context.textAlign = "center";

                context.fillStyle = "#F47721";

                context.font = "bold 36px Arial, sans-serif";

                context.fillText("HANUMAN", width / 2, y);

                y += 35;

                context.fillStyle = "#102B52";

                context.font = "bold 18px Arial, sans-serif";

                context.fillText("CALL TAXI · VELLORE", width / 2, y);

                y += 35;

                context.strokeStyle = "#E5E8EC";

                context.lineWidth = 2;

                context.beginPath();

                context.moveTo(margin, y);

                context.lineTo(width - margin, y);

                context.stroke();

                y += 52;

                context.fillStyle = "#F47721";

                context.font = "bold 16px Arial, sans-serif";

                context.fillText("BOOKING REQUEST", width / 2, y);

                y += 43;

                context.fillStyle = "#102B52";

                context.font = "bold 30px Arial, sans-serif";

                context.fillText("Request received", width / 2, y);

                y += 50;

                context.strokeStyle = "#F47721";

                context.lineWidth = 2;

                context.strokeRect(width / 2 - 200, y - 32, 400, 48);

                context.fillStyle = "#102B52";

                context.font = "bold 18px Arial, sans-serif";

                context.fillText("Reference: " + bookingId, width / 2, y);

                y += 48;

                context.textAlign = "left";

                rows.forEach(function (row) {

                    if (row.section) {

                        y += 12;

                        context.fillStyle = "#102B52";

                        context.font = "bold 16px Arial, sans-serif";

                        context.fillText(row.section, margin, y);

                        y += 19;

                        context.strokeStyle = "#E5E8EC";

                        context.beginPath();

                        context.moveTo(margin, y);

                        context.lineTo(width - margin, y);

                        context.stroke();

                        y += 24;

                        return;

                    }

                    context.fillStyle = "#526174";

                    context.font = "24px Arial, sans-serif";

                    context.fillText(row.label, margin, y);

                    context.fillStyle = row.fare ? "#F47721" : "#172D4C";

                    context.font = row.fare ? "bold 32px Arial, sans-serif" : "24px Arial, sans-serif";

                    row.lines.forEach(function (line, index) {

                        context.fillText(line, margin + 300, y + index * 36, contentWidth - 300);

                    });

                    y += row.height;

                    context.strokeStyle = "#E8EBEF";

                    context.beginPath();

                    context.moveTo(margin, y - 7);

                    context.lineTo(width - margin, y - 7);

                    context.stroke();

                });

                y += 24;

                context.textAlign = "center";

                context.fillStyle = "#526174";

                context.font = "20px Arial, sans-serif";

                context.fillText("This is a booking request receipt, not a payment receipt.", width / 2, y);

                y += 31;

                context.fillText("Your ride and final fare will be confirmed by our team.", width / 2, y);

                resolve(canvas);

            };

            mark.onerror = function () {

                reject(new Error("Receipt logo could not be loaded."));

            };

            mark.src = new URL("assets/images/favicon.png", window.location.href).href;

        });

    }



    function exportBookingReceipt(share) {

        var payload = receiptDialog._receiptPayload;

        if (!payload) return Promise.reject(new Error("Receipt details are unavailable."));

        var feedback = document.getElementById("bookingReceiptFeedback");

        feedback.textContent = "";

        return receiptCanvas(payload, receiptDialog._receiptQuote, receiptDialog._receiptBookingId).then(function (canvas) {

            return new Promise(function (resolve, reject) {

                canvas.toBlob(function (blob) {

                    if (!blob) {

                        reject(new Error("Receipt PNG could not be created."));

                        return;

                    }

                    resolve(blob);

                }, "image/png");

            });

        }).then(function (blob) {

            var filename = "hanuman-call-taxi-" + receiptDialog._receiptBookingId + ".png";

            if (share && navigator.share && navigator.canShare) {

                var file = new File([blob], filename, { type: "image/png" });

                if (navigator.canShare({ files: [file] })) {

                    return navigator.share({ files: [file], title: "Hanuman Call Taxi booking request receipt" });

                }

            }

            if (share) throw new Error("PNG sharing is not available on this device. Use Download PNG instead.");

            var objectUrl = URL.createObjectURL(blob);

            var link = document.createElement("a");

            link.href = objectUrl;

            link.download = filename;

            link.click();

            window.setTimeout(function () { URL.revokeObjectURL(objectUrl); }, 1000);

        }).catch(function (error) {

            feedback.textContent = error.message || "Receipt PNG could not be exported.";

        });

    }



    function showBookingReceipt(payload, quote, bookingId) {

        var content = document.getElementById("bookingReceiptContent");

        var reference = document.getElementById("bookingReceiptReference");

        var rows = bookingReceiptRows(payload, quote);

        content.replaceChildren();

        reference.textContent = "Reference: " + bookingId;

        var section = null;

        rows.forEach(function (row) {

            if (row.section) {

                section = document.createElement("section");

                section.className = "hct-receipt-section";

                var heading = document.createElement("h3");

                heading.textContent = row.section;

                section.appendChild(heading);

                content.appendChild(section);

                return;

            }

            var line = document.createElement("div");

            line.className = "hct-receipt-row" + (row.fare ? " is-fare" : "");

            var label = document.createElement("span");

            var value = document.createElement("strong");

            label.textContent = row.label;

            value.textContent = row.value;

            line.append(label, value);

            section.appendChild(line);

        });

        document.getElementById("bookingReceiptFeedback").textContent = "";

        receiptDialog._receiptPayload = payload;

        receiptDialog._receiptQuote = quote;

        receiptDialog._receiptBookingId = bookingId;

        receiptDialog.showModal();

    }



    function showConfirmation(bookingId, name) {

        var content = document.querySelector(".hct-customer-form");

        content.innerHTML = "";

        var title = document.createElement("h2");

        var body = document.createElement("p");

        var id = document.createElement("strong");

        var close = document.createElement("button");

        title.textContent = "Booking request received";

        body.textContent = "Thank you, " + name + ". Our team will contact you shortly. Your request reference is ";

        id.textContent = bookingId;

        close.className = "hct-primary-button";

        close.type = "button";

        close.textContent = "DONE";

        close.addEventListener("click", function () { dialog.close(); });

        body.appendChild(id);

        content.append(title, body, close);

    }



    document.querySelectorAll(".hct-booking-mode-option").forEach(function (button) {

        button.addEventListener("click", function () {

            setBookingMode(button.dataset.bookingMode, true);

        });

    });



    document.getElementById("useCurrentLocation").addEventListener("click", function () {

        requestCurrentLocation(true);

    });



    pickupTime.addEventListener("change", function () {

        pickupTime.dispatchEvent(new Event("input", { bubbles: true }));

    });



    document.querySelectorAll(".hct-trip-tab").forEach(function (button) {

        button.addEventListener("click", function () {

            selectServiceTab(button.dataset.service);

        });

    });



    oneWaySelector.addEventListener("click", function () {

        if (serviceType === "outstation") outstationMode = "one_way";

        setTripType("one-way", true);

    });



    dropSelector.addEventListener("click", function () {

        outstationMode = "only_drop";

        setTripType("one-way", true);

    });



    roundTripSelector.addEventListener("click", function () {

        setTripType("round-trip", true);

    });



    acTypeSelector.addEventListener("change", function () {

        updateFare();

        updateBookButton();

    });

    rentalHoursSelector.addEventListener("change", function () {

        if (rentalHoursSelector.value) detectServiceType();

        updateFare();

        if (serviceType === "rental" && !document.getElementById("availableCarsPanel").hidden) renderAvailableCars();

        updateBookButton();

    });



    var menuToggle = document.getElementById("hctMenuToggle");

    menuToggle.addEventListener("click", function () {

        var isOpen = menuToggle.getAttribute("aria-expanded") === "true";

        menuToggle.setAttribute("aria-expanded", String(!isOpen));

        menuToggle.setAttribute("aria-label", isOpen ? "Open navigation" : "Close navigation");

        document.getElementById("hctNavigation").classList.toggle("is-open", !isOpen);

    });



    [pickup, drop, pickupDate, pickupTime].forEach(function (input) {

        input.addEventListener("input", function () {

            if (input === pickup) {

                locationDetails.pickup = null;

                if (!settingPickupFromCurrentLocation) {

                    locationRequestId += 1;

                    var formMessage = document.getElementById("formMessage");

                    if (/current location|location access|getting your location/i.test(formMessage.textContent)) {

                        formMessage.textContent = "";

                    }

                }

            }

            if (input === drop) locationDetails.destination = null;
            if (input === pickup || input === drop) {
                localPickupDistanceKm = null;
                localRadiusRequiresManual = false;
                localRadiusCheckFailed = false;
                refreshLocalRadiusNotice();
            }

            if (input === pickup || input === drop) {

                locationTypeConfirmed = false;

                detectServiceType();

            }

            document.getElementById("availableCarsPanel").hidden = true;

            document.getElementById("routeFrom").textContent = pickup.value.trim() || "Vellore";

            document.getElementById("routeTo").textContent = drop.value.trim() || "Destination";

            clearRouteState();

            updateBookButton();

        });

    });



    pickup.addEventListener("hct:place-resolved", function (event) {

        locationDetails.pickup = event.detail;

        detectServiceType();

        updateBookButton();

    });

    drop.addEventListener("hct:place-resolved", function (event) {

        locationDetails.destination = event.detail;

        detectServiceType();

        updateBookButton();

    });



    passengers.addEventListener("change", function () {

        updateBookButton();

        if (carDetailsDialog.open) updateCarDetails();

    });

    document.getElementById("carDetailsPassengers").addEventListener("change", function (event) {

        passengers.value = event.target.value;

        passengers.dispatchEvent(new Event("change", { bubbles: true }));

    });



    document.getElementById("calculateRoute").addEventListener("click", calculateRoute);

    document.getElementById("retryAvailableCars").addEventListener("click", calculateRoute);

    function openBookingDialogForUser(auth) {

        if (!auth.user || !tripIsValid(true) || !selectedVehicle) return;

        document.getElementById("bookingDialogIntro").textContent = "Your verified account details will be used for this booking. The request will open in WhatsApp addressed to Hanuman Call Taxi.";

        document.getElementById("customerName").value = auth.user.name;

        document.getElementById("customerName").readOnly = true;

        document.getElementById("customerMobile").value = auth.user.mobile;

        document.getElementById("customerMobile").readOnly = true;

        document.getElementById("customerMobileLabel").textContent = "Verified mobile number";

        document.getElementById("bookingSummary").textContent = summaryText();

        document.getElementById("customerError").textContent = "";

        dialog.showModal();

        document.getElementById("customerName").focus();

    }



    function openGuestBookingDialog() {

        if (!tripIsValid(true) || !selectedVehicle) return;

        document.getElementById("bookingDialogIntro").textContent = "Continue as a guest by entering your name and mobile number. This request is sent to WhatsApp only and is not saved to an account or booking history.";

        document.getElementById("customerName").value = "";

        document.getElementById("customerName").readOnly = false;

        document.getElementById("customerMobile").value = "+91 ";

        document.getElementById("customerMobile").readOnly = false;

        document.getElementById("customerMobileLabel").textContent = "Mobile number";

        document.getElementById("customerMobile").placeholder = "+91 9876543210";

        document.getElementById("bookingSummary").textContent = summaryText();

        document.getElementById("customerError").textContent = "";

        dialog.showModal();

        document.getElementById("customerName").focus();

    }



    function continueToBooking() {
        if (manualLocalConfirmationRequired()) {
            document.getElementById("localServiceRadiusNotice").scrollIntoView({ behavior: "smooth", block: "center" });
            return;
        }

        window.HCT_AUTH_READY.then(function (auth) {

            if (!auth.user) {

                openGuestBookingDialog();

                return;

            }

            openBookingDialogForUser(auth);

        });

    }



    function closeCarDetails() {

        if (carDetailsDialog.open) carDetailsDialog.close();

    }



    document.getElementById("closeCarDetails").addEventListener("click", closeCarDetails);

    document.getElementById("cancelCarDetails").addEventListener("click", closeCarDetails);

    document.getElementById("continueCarBooking").addEventListener("click", function () {

        if (!selectedVehicle || !tripIsValid(true)) return;

        closeCarDetails();

        continueToBooking();

    });

    carDetailsDialog.addEventListener("click", function (event) {

        if (event.target === carDetailsDialog) closeCarDetails();

    });



    document.getElementById("closeBooking").addEventListener("click", function () { dialog.close(); });

    dialog.addEventListener("click", function (event) {

        if (event.target === dialog) dialog.close();

    });

    document.getElementById("closeBookingReceipt").addEventListener("click", function () { receiptDialog.close(); });

    document.getElementById("doneBookingReceipt").addEventListener("click", function () { receiptDialog.close(); });

    document.getElementById("downloadBookingReceipt").addEventListener("click", function () {

        exportBookingReceipt(false);

    });

    document.getElementById("shareBookingReceipt").addEventListener("click", function () {

        exportBookingReceipt(true);

    });

    receiptDialog.addEventListener("click", function (event) {

        if (event.target === receiptDialog) receiptDialog.close();

    });



    customerForm.addEventListener("submit", function (event) {

        event.preventDefault();

        if (isSubmitting || !tripIsValid(true) || !selectedVehicle || !customerIsValid()) return;

        setSubmitting(true);

        var payload = bookingPayload();



        var whatsappWindow = window.open("about:blank", "_blank");

        if (!whatsappWindow) {

            setSubmitting(false);

            document.getElementById("customerError").textContent = "Allow pop-ups to continue to WhatsApp.";

            return;

        }



        if (!window.HCT_AUTH || !window.HCT_AUTH.user) {

            var guestQuote = fareFor(selectedVehicle);

            dialog.close();

            showBookingReceipt(payload, guestQuote, "Guest WhatsApp request (not saved)");

            exportBookingReceipt(false);

            openWhatsApp(payload, guestQuote, whatsappWindow, null, payload.customer);

            document.getElementById("formMessage").textContent = "Guest request opened in WhatsApp. It is not saved or confirmed until you send it and our team responds.";

            setSubmitting(false);

            return;

        }



        fetch(config.bookingEndpoint, {

            method: "POST",

            credentials: "same-origin",

            headers: {

                "Content-Type": "application/json",

                "X-CSRF-Token": window.HCT_AUTH.csrfToken

            },

            body: JSON.stringify(payload)

        }).then(function (response) {

            return response.json().then(function (result) {

                if (!response.ok) {

                    throw new Error(result.error || "We couldn't validate the fare. Please contact us for confirmation.");

                }

                return result;

            });

        }).then(function (result) {

            debugFare("booking API response", result);

            if (!result.bookingId) throw new Error("The server did not save your booking request.");

            if (result.trip && typeof result.trip === "object") payload.trip = result.trip;

            dialog.close();

            showBookingReceipt(payload, result.quote, result.bookingId);

            exportBookingReceipt(false);

            openWhatsApp(payload, result.quote, whatsappWindow, result.bookingId, result.customer);

            document.getElementById("formMessage").textContent = !result.quote || result.quote.farePending

                ? "Booking " + result.bookingId + " is saved. The fare will be confirmed by our team in WhatsApp."

                : "Booking " + result.bookingId + " is saved. Its server-calculated fare is included in WhatsApp.";

        }).catch(function (error) {

            if (whatsappWindow && !whatsappWindow.closed) whatsappWindow.close();

            document.getElementById("customerError").textContent = error.message || "We couldn't calculate the fare. Please try again or contact us.";

        }).finally(function () {

            setSubmitting(false);

        });

    });



    pickupDate.min = localDateValue(new Date());

    pickupDate.addEventListener("change", function () {

        if (bookingMode === "later") {

            var earliest = pickupDate.value === localDateValue(new Date()) ? new Date() : null;

            populateTimeOptions(pickupTime, pickupDate.value, earliest, pickupTime.value);

            if (!pickupTime.value) pickupTime.selectedIndex = pickupTime.options.length > 1 ? 1 : 0;

        }

    });



    window.HCTBooking = {

        initializeAutocomplete: function () {

            window.HCTMaps.initializeAutocomplete(pickup);

            window.HCTMaps.initializeAutocomplete(drop);

        }

    };



    if (window.google && window.google.maps && window.google.maps.places) {

        window.HCTBooking.initializeAutocomplete();

    }

    initDateTimePickers();

    setBookingMode("now", false);

    if (!pickup.value.trim()) requestCurrentLocation(false);

    window.setInterval(function () {

        if (bookingMode === "now") updateImmediateDeparture(false);

    }, 60000);

    fetch(config.bookingEndpoint, { headers: { "Accept": "application/json" } }).then(function (response) {

        if (!response.ok) throw new Error("Pricing information is unavailable.");

        return response.json();

    }).then(function (result) {

        debugFare("pricing API response", result);

        pricing = result;

        if (!pricing.bookingTypes || !pricing.vehicles || !pricing.vehicleSeats || !pricing.rental || !pricing.local || !pricing.airport || !pricing.outstation) {

            throw new Error("Pricing configuration is incomplete.");

        }

        document.querySelectorAll(".hct-trip-tab").forEach(function (button) {

            button.disabled = !pricing.bookingTypes[button.dataset.service];

            button.hidden = button.disabled;

        });

        renderVehicles();

        renderRentalPackages();

        updateFare();

        detectServiceType();

        if (pendingServiceType) {

            var requestedServiceType = pendingServiceType;

            pendingServiceType = null;

            selectServiceTab(requestedServiceType);

        }

    }).catch(function (error) {

        document.getElementById("formMessage").textContent = window.location.protocol === "file:"

            ? "Pricing and vehicle options need PHP to run. Start a PHP server in this folder and open the site at http://127.0.0.1:8000."

            : error.message + " Please contact us to request a booking.";

        document.getElementById("calculateRoute").disabled = true;

        document.getElementById("searchAvailableCars").disabled = true;

    });



    function renderRentalPackages() {

        var list = document.getElementById("rentalPackageList");

        if (!list || !pricing) return;

        list.replaceChildren();

        if (!pricing.bookingTypes.rental) {

            list.textContent = "Rental bookings are currently unavailable.";

            return;

        }

        pricing.rental.priceOptions.forEach(function (priceOption) {

            priceOption.packages.forEach(function (packageDetails) {

                var card = document.createElement("article");

                var heading = document.createElement("strong");

                var included = document.createElement("span");

                card.className = "package-card";

                heading.className = "package-hours";

                included.className = "package-km";

                heading.textContent = packageDetails.hours + (packageDetails.hours === 1 ? " Hour" : " Hours")

                    + " · " + packageDetails.includedKm + " KM";

                included.textContent = "Included distance · " + pricing.rental.vehicleCategory + " · " + priceOption.label;

                card.append(heading, included);

                list.appendChild(card);

            });

        });

    }

}());







