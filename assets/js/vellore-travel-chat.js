(function () {
    "use strict";

    var config = window.HCT_CONFIG;
    var panel = document.getElementById("hctChatPanel");
    var launcher = document.getElementById("hctChatLauncher");
    var closeButton = document.getElementById("hctChatClose");
    var messages = document.getElementById("hctChatMessages");
    var form = document.getElementById("hctChatForm");
    var input = document.getElementById("hctChatInput");

    function addMessage(text, sender) {
        var message = document.createElement("p");
        message.className = "hct-chat-message hct-chat-message--" + sender;
        message.textContent = text;
        messages.appendChild(message);
        messages.scrollTop = messages.scrollHeight;
    }

    function addAction(label, href, question) {
        var link = document.createElement("a");
        link.href = href || ("https://wa.me/" + config.whatsappNumber + "?text=" + encodeURIComponent("Hello Hanuman Call Taxi, I have a question about visiting Vellore: " + question));
        if (!href) {
            link.target = "_blank";
            link.rel = "noopener noreferrer";
        }
        link.textContent = label;
        if (href === "#booking") {
            link.addEventListener("click", function () { setOpen(false); });
        }
        var paragraph = document.createElement("p");
        paragraph.className = "hct-chat-message hct-chat-message--bot";
        paragraph.appendChild(link);
        messages.appendChild(paragraph);
        messages.scrollTop = messages.scrollHeight;
    }

    function replyTo(question) {
        var text = question.toLowerCase();
        if (/\b(hi|hello|hey|good morning|good evening)\b/.test(text)) {
            return { text: "Hello! I can suggest Vellore places, help plan a short visit, or point you to the taxi booking form." };
        }
        if (/\b(thank|thanks|thank you)\b/.test(text)) {
            return { text: "You’re welcome! If you need a ride, use the booking form or ask our taxi team on WhatsApp." };
        }
        if (/\b(open|closed|timing|timings|opening hours|ticket|tickets|entry fee|today)\b/.test(text)) {
            return { text: "Venue hours, entry rules, and availability can change, so please check with the venue before travelling. I can suggest places, or you can ask our taxi team about a ride." };
        }
        if (/\b(half.?day|itinerary|plan|route for sightseeing|one day|full day)\b/.test(text)) {
            return { text: "For a simple Vellore visit, consider Vellore Fort and Jalakandeswarar Temple, then the Government Museum nearby. If you have more time, you could add Sripuram Golden Temple or Palamathi Hills. Check current venue details and travel time before setting out." };
        }
        if (/\b(taxi|cab|book|booking|fare|price|driver|pickup|pick up|ride|airport|distance|route|travel to)\b/.test(text)) {
            return { text: "For a taxi, use the booking form on this page or message our taxi team. For custom routes and questions, WhatsApp will open with your message ready.", booking: true, contact: true };
        }
        if (/\b(place|visit|tour|sight|see|attraction|vellore|temple|fort|museum|golden|sripuram|palamathi|amirthi|yelagiri|hill)\b/.test(text)) {
            return { text: "Popular places to consider:\n• Vellore Fort, Jalakandeswarar Temple, and the Government Museum\n• Sripuram Golden Temple\n• Palamathi Hills\n• Amirthi Zoological Park\nYelagiri is a separate hill-station trip outside Vellore. Check each venue’s current hours and travel conditions before going." };
        }
        return { text: "I can suggest Vellore places or a short sightseeing plan. For other questions, send your message to our taxi team on WhatsApp.", contact: true };
    }

    function submitQuestion(question) {
        var trimmedQuestion = question.trim();
        if (!trimmedQuestion) return;
        addMessage(trimmedQuestion, "user");
        var reply = replyTo(trimmedQuestion);
        addMessage(reply.text, "bot");
        if (reply.booking) addAction("Open taxi booking form", "#booking");
        if (reply.contact) addAction("Ask the taxi team on WhatsApp", "", trimmedQuestion);
    }

    function setOpen(open) {
        panel.hidden = !open;
        launcher.setAttribute("aria-expanded", String(open));
        if (open) input.focus();
        else launcher.focus();
    }

    launcher.addEventListener("click", function () {
        setOpen(panel.hidden);
    });
    closeButton.addEventListener("click", function () {
        setOpen(false);
    });
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && !panel.hidden) setOpen(false);
    });
    form.addEventListener("submit", function (event) {
        event.preventDefault();
        submitQuestion(input.value);
        input.value = "";
        input.focus();
    });
    document.querySelectorAll("[data-chat-question]").forEach(function (button) {
        button.addEventListener("click", function () {
            submitQuestion(button.dataset.chatQuestion);
        });
    });
})();
