(function () {
    "use strict";

    var packageList = document.getElementById("rentalPackageList");
    if (!packageList) return;

    fetch("pricing.php", { headers: { "Accept": "application/json" } }).then(function (response) {
        if (!response.ok) throw new Error("Rental pricing could not be loaded.");
        return response.json();
    }).then(function (pricing) {
        packageList.replaceChildren();
        if (!pricing.bookingTypes.rental) {
            packageList.textContent = "Rental bookings are currently unavailable.";
            return;
        }
        pricing.rental.priceOptions.forEach(function (priceOption) {
            priceOption.packages.forEach(function (packageDetails) {
                var card = document.createElement("article");
                var heading = document.createElement("strong");
                var included = document.createElement("span");
                var priceDiv = document.createElement("div");

                card.className = "package-card";
                heading.className = "package-hours";
                included.className = "package-km";
                priceDiv.className = "package-price";

                heading.textContent = packageDetails.hours + (packageDetails.hours === 1 ? " Hour" : " Hours")
                    + " · " + packageDetails.includedKm + " KM";
                included.textContent = "Included distance · " + priceOption.label;

                var acPrice = packageDetails.priceByAcType ? packageDetails.priceByAcType.ac : packageDetails.price;
                var nonAcPrice = packageDetails.priceByAcType ? packageDetails.priceByAcType.non_ac : null;
                if (nonAcPrice && nonAcPrice !== acPrice) {
                    priceDiv.textContent = "₹" + nonAcPrice + " (Non-AC) / ₹" + acPrice + " (AC)";
                } else {
                    priceDiv.textContent = "₹" + acPrice;
                }

                card.append(heading, included, priceDiv);
                packageList.appendChild(card);
            });
        });
    }).catch(function (err) {
        console.error(err);
        packageList.textContent = "Current rental packages are temporarily unavailable. Please contact us for pricing.";
    });
}());
