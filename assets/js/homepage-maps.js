(function () {
    "use strict";

    var config = window.HCT_CONFIG;
    var map;
    var directionsService;
    var outboundRenderer;
    var returnRenderer;
    var readyPromise;
    var resolveMapsReady;
    var placesLibraryPromise;
    var autocompleteInstances = new WeakMap();

    function showMapsConfigurationNotice(message) {
        var error = document.getElementById("mapError");
        var canvas = document.getElementById("mapCanvas");
        var placeholder = document.getElementById("mapPlaceholder");
        if (error) {
            error.hidden = false;
            error.textContent = message;
        }
        if (canvas) canvas.hidden = true;
        if (placeholder) placeholder.hidden = false;
    }

    window.gm_authFailure = function () {
        showMapsConfigurationNotice("Google Maps needs billing and API access enabled for this key. You can still enter addresses and request a booking.");
    };

    function createRenderers() {
        outboundRenderer = new google.maps.DirectionsRenderer({
            map: map,
            suppressMarkers: false,
            polylineOptions: { strokeColor: "#078bd5", strokeWeight: 5 }
        });
        returnRenderer = new google.maps.DirectionsRenderer({
            map: map,
            suppressMarkers: true,
            polylineOptions: { strokeColor: "#f06b27", strokeWeight: 4, strokeOpacity: 0.8 }
        });
    }

    function initializeMap() {
        var canvas = document.getElementById("mapCanvas");
        var placeholder = document.getElementById("mapPlaceholder");

        if (!window.google || !canvas || map) return;

        map = new google.maps.Map(canvas, {
            center: { lat: 12.9313, lng: 79.1197 },
            zoom: 12,
            mapTypeControl: false,
            streetViewControl: false,
            fullscreenControl: false
        });
        directionsService = new google.maps.DirectionsService();
        createRenderers();
        placeholder.hidden = true;
        canvas.hidden = false;
        window.setTimeout(function () {
            var mapFrame = document.getElementById("mapFrame");
            if (mapFrame && mapFrame.textContent.indexOf("This page can't load Google Maps correctly") !== -1) {
                showMapsConfigurationNotice("Google Maps needs billing and API access enabled for this key. You can still enter addresses and request a booking.");
            }
        }, 700);
    }

    function loadMaps() {
        if (window.google && window.google.maps && directionsService) {
            return Promise.resolve();
        }
        if (readyPromise) return readyPromise;
        if (!config.googleMapsApiKey) {
            return Promise.reject(new Error("Google Maps is not configured yet. You can still send your booking request for a fare confirmation."));
        }

        readyPromise = new Promise(function (resolve, reject) {
            var script = document.createElement("script");
            resolveMapsReady = resolve;
            script.src = "https://maps.googleapis.com/maps/api/js?key=" + encodeURIComponent(config.googleMapsApiKey) + "&callback=initializeHctGoogleMaps&v=weekly";
            script.async = true;
            script.defer = true;
            script.onerror = function () {
                readyPromise = null;
                reject(new Error("We couldn't load Google Maps. Please check the locations and try again, or send a booking request."));
            };
            document.head.appendChild(script);
        });
        return readyPromise;
    }

    function route(origin, destination) {
        return new Promise(function (resolve, reject) {
            directionsService.route({
                origin: origin,
                destination: destination,
                travelMode: google.maps.TravelMode.DRIVING,
                provideRouteAlternatives: true,
                region: "IN"
            }, function (result, status) {
                if (status !== "OK" || !result.routes || !result.routes.length) {
                    var message = status === "REQUEST_DENIED"
                        ? "Route calculation is not enabled for this Maps key yet. You can still send a booking request for confirmation."
                        : "We couldn't find a driving route for those locations. Please check the addresses.";
                    reject(new Error(message));
                    return;
                }
                var shortest = result.routes.reduce(function (best, candidate, index) {
                    var meters = (candidate.legs || []).reduce(function (sum, leg) {
                        return sum + (leg.distance ? leg.distance.value : 0);
                    }, 0);
                    return !best || meters < best.meters ? { index: index, meters: meters } : best;
                }, null);
                var selectedRoute = result.routes[shortest.index];
                if (!selectedRoute.legs || !selectedRoute.legs.length) {
                    reject(new Error("We couldn't find a driving route for those locations. Please check the addresses."));
                    return;
                }
                // Make the chosen distance-minimum the only route passed to the
                // renderer, so it cannot fall back to Google's default route.
                var selectedResult = Object.assign({}, result, { routes: [selectedRoute] });
                resolve({
                    result: selectedResult,
                    routeIndex: 0,
                    meters: shortest.meters,
                    seconds: selectedRoute.legs.reduce(function (sum, routeLeg) {
                        return sum + (routeLeg.duration ? routeLeg.duration.value : 0);
                    }, 0)
                });
            });
        });
    }

    function isAirportPlace(types, label) {
        var firstAddressPart = String(label || "").split(",")[0];
        return (Array.isArray(types) && types.indexOf("airport") !== -1) || /\bairport\b/i.test(firstAddressPart);
    }

    function reverseGeocode(latitude, longitude) {
        return loadMaps().then(function () {
            return new Promise(function (resolve, reject) {
                new google.maps.Geocoder().geocode({
                    location: { lat: latitude, lng: longitude },
                    region: "IN"
                }, function (results, status) {
                    if (status !== "OK" || !results || !results.length) {
                        reject(new Error("We couldn't turn your current location into an address."));
                        return;
                    }
                    var result = results.find(function (item) {
                        return item.place_id && item.formatted_address;
                    });
                    if (!result) {
                        reject(new Error("We couldn't find an address for your current location."));
                        return;
                    }
                    var components = result.address_components || [];
                    var cityComponent = components.find(function (component) {
                        return component.types.indexOf("locality") !== -1;
                    }) || components.find(function (component) {
                        return component.types.indexOf("postal_town") !== -1;
                    }) || components.find(function (component) {
                        return component.types.indexOf("administrative_area_level_3") !== -1;
                    }) || components.find(function (component) {
                        return component.types.indexOf("administrative_area_level_2") !== -1;
                    }) || components.find(function (component) {
                        return component.types.indexOf("sublocality_level_1") !== -1;
                    });
                    resolve({
                        address: result.formatted_address,
                        place: {
                            placeId: result.place_id,
                            city: cityComponent ? cityComponent.long_name : "",
                            isAirport: isAirportPlace(result.types, result.formatted_address)
                        }
                    });
                });
            });
        });
    }

    function measureDistance(origin, destination) {
        return loadMaps().then(function () {
            return route(origin, destination).then(function (result) {
                return result.meters / 1000;
            });
        });
    }

    function calculateTrip(origin, destination, isRoundTrip) {
        return loadMaps().then(function () {
            return route(origin, destination).then(function (outbound) {
                if (!isRoundTrip) {
                    outboundRenderer.setDirections(outbound.result);
                    outboundRenderer.setRouteIndex(outbound.routeIndex);
                    return {
                        outboundKm: outbound.meters / 1000,
                        returnKm: 0,
                        distanceKm: outbound.meters / 1000,
                        durationMinutes: outbound.seconds / 60,
                        outboundDurationMinutes: outbound.seconds / 60
                    };
                }
                outboundRenderer.setDirections(outbound.result);
                outboundRenderer.setRouteIndex(outbound.routeIndex);
                return {
                    outboundKm: outbound.meters / 1000,
                    returnKm: outbound.meters / 1000,
                    distanceKm: outbound.meters * 2 / 1000,
                    durationMinutes: outbound.seconds * 2 / 60,
                    outboundDurationMinutes: outbound.seconds / 60
                };
            });
        });
    }

    function clearRoute() {
        if (!map || !outboundRenderer) return;
        outboundRenderer.setMap(null);
        returnRenderer.setMap(null);
        createRenderers();
    }

    function initializeAutocomplete(input) {
        if (!input || autocompleteInstances.has(input)) return;

        var list = document.getElementById(input.getAttribute("aria-controls"));
        var timer;
        var requestId = 0;
        var activeIndex = -1;
        var predictions = [];

        function closeList() {
            list.hidden = true;
            list.replaceChildren();
            input.setAttribute("aria-expanded", "false");
            input.removeAttribute("aria-activedescendant");
            activeIndex = -1;
        }

        function choosePrediction(prediction) {
            var selectedText = prediction.text.toString();
            input.value = selectedText;
            closeList();
            input.dispatchEvent(new Event("input", { bubbles: true }));
            input.dispatchEvent(new Event("change", { bubbles: true }));
            var selectionRequestId = requestId;

            prediction.toPlace().fetchFields({
                fields: ["id", "types", "addressComponents"]
            }).then(function (place) {
                if (selectionRequestId !== requestId || input.value.trim() !== selectedText.trim()) return;
                var components = place.addressComponents || [];
                var cityComponent = components.find(function (component) {
                    return component.types.indexOf("locality") !== -1;
                }) || components.find(function (component) {
                    return component.types.indexOf("postal_town") !== -1;
                }) || components.find(function (component) {
                    return component.types.indexOf("administrative_area_level_3") !== -1;
                }) || components.find(function (component) {
                    return component.types.indexOf("administrative_area_level_2") !== -1;
                }) || components.find(function (component) {
                    return component.types.indexOf("sublocality_level_1") !== -1;
                });
                input.dispatchEvent(new CustomEvent("hct:place-resolved", {
                    bubbles: true,
                    detail: {
                        placeId: place.id || prediction.placeId,
                        city: cityComponent ? cityComponent.longText : "",
                        isAirport: isAirportPlace(place.types, selectedText)
                    }
                }));
            }).catch(function () {
                if (selectionRequestId !== requestId || input.value.trim() !== selectedText.trim()) return;
                input.dispatchEvent(new CustomEvent("hct:place-resolved", {
                    bubbles: true,
                    detail: {
                        placeId: prediction.placeId,
                        city: "",
                        isAirport: isAirportPlace([], selectedText)
                    }
                }));
                var message = document.getElementById("formMessage");
                if (message) {
                    message.textContent = "We couldn't verify this place. Choose a trip type manually or select another place suggestion.";
                }
            });
        }

        function renderPredictions(items) {
            predictions = items;
            list.replaceChildren();
            items.forEach(function (prediction, index) {
                var item = document.createElement("li");
                var button = document.createElement("button");
                var icon = document.createElementNS("http://www.w3.org/2000/svg", "svg");
                var use = document.createElementNS("http://www.w3.org/2000/svg", "use");
                var text = document.createElement("span");
                var mainText = document.createElement("strong");
                var secondaryText = document.createElement("small");
                var structuredFormat = prediction.structuredFormat || {};
                var primaryLabel = structuredFormat.mainText || prediction.mainText;
                var secondaryLabel = structuredFormat.secondaryText || prediction.secondaryText;

                button.type = "button";
                button.id = input.id + "-suggestion-" + index;
                button.setAttribute("role", "option");
                button.setAttribute("aria-selected", "false");
                icon.setAttribute("aria-hidden", "true");
                use.setAttribute("href", "assets/images/hct-icons.svg#pin");
                icon.appendChild(use);
                mainText.textContent = primaryLabel ? primaryLabel.toString() : prediction.text.toString();
                secondaryText.textContent = secondaryLabel ? secondaryLabel.toString() : "";
                text.append(mainText, secondaryText);
                button.append(icon, text);
                button.addEventListener("mousedown", function (event) { event.preventDefault(); });
                button.addEventListener("click", function () { choosePrediction(prediction); });
                item.appendChild(button);
                list.appendChild(item);
            });
            list.hidden = items.length === 0;
            input.setAttribute("aria-expanded", String(items.length > 0));
        }

        function loadPlacesLibrary() {
            if (!placesLibraryPromise) {
                placesLibraryPromise = google.maps.importLibrary("places");
            }
            return placesLibraryPromise;
        }

        input.addEventListener("input", function (event) {
            var query = input.value.trim();
            var currentRequest = ++requestId;
            window.clearTimeout(timer);

            // Selecting a suggestion dispatches a synthetic input event so the
            // booking form can refresh. Do not autocomplete the already chosen
            // address again; that stale list can overlap the other location field.
            if (event && !event.isTrusted) {

                closeList();

                return;

            }
            if (query.length < 3) {
                closeList();
                return;
            }
            timer = window.setTimeout(function () {
                loadPlacesLibrary().then(function (places) {
                    return places.AutocompleteSuggestion.fetchAutocompleteSuggestions({
                        input: query,
                        includedRegionCodes: ["in"],
                        language: "en",
                        region: "in"
                    });
                }).then(function (response) {
                    if (currentRequest !== requestId) return;
                    renderPredictions((response.suggestions || []).map(function (suggestion) {
                        return suggestion.placePrediction;
                    }).filter(Boolean));
                }).catch(function () {
                    if (currentRequest !== requestId) return;
                    closeList();
                    var message = document.getElementById("formMessage");
                    message.textContent = "Google address suggestions are unavailable. Check Maps billing and Places API access, or enter the full address manually.";
                });
            }, 250);
        });

        input.addEventListener("keydown", function (event) {
            if (list.hidden || !predictions.length) return;
            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                event.preventDefault();
                activeIndex = (activeIndex + (event.key === "ArrowDown" ? 1 : predictions.length - 1)) % predictions.length;
                var options = list.querySelectorAll("[role='option']");
                options.forEach(function (option, index) {
                    var active = index === activeIndex;
                    option.setAttribute("aria-selected", String(active));
                    if (active) {
                        input.setAttribute("aria-activedescendant", option.id);
                        option.scrollIntoView({ block: "nearest" });
                    }
                });
            } else if (event.key === "Enter" && activeIndex >= 0) {
                event.preventDefault();
                choosePrediction(predictions[activeIndex]);
            } else if (event.key === "Escape") {
                closeList();
            }
        });

        input.addEventListener("blur", function () {
            window.setTimeout(closeList, 120);
        });

        autocompleteInstances.set(input, closeList);
    }

    window.initializeHctGoogleMaps = function () {
        initializeMap();
        if (window.HCTBooking) window.HCTBooking.initializeAutocomplete();
        if (resolveMapsReady) {
            resolveMapsReady();
            resolveMapsReady = null;
        }
    };

    window.HCTMaps = {
        calculateTrip: calculateTrip,
        reverseGeocode: reverseGeocode,
        measureDistance: measureDistance,
        clearRoute: clearRoute,
        load: loadMaps,
        initializeAutocomplete: initializeAutocomplete
    };

    if (config.googleMapsApiKey) {
        loadMaps().catch(function () {
            var error = document.getElementById("mapError");
            error.hidden = false;
            error.textContent = "Google Maps could not be loaded. A booking request is still available.";
        });
    }
}());
