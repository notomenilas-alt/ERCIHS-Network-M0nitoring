/* ==============================
   ERCIHS NETWORK MONITORING
   ============================== */


const STATUS_URL = "api/status.php";
const SCAN_URL = "api/scan.php";
const POLL_INTERVAL_MS = 60000;

const BUILDING_LABELS = {
    operational: "Operational",
    unstable: "Unstable",
    problem: "Problem Detected"
};

const DEVICE_LABELS = {
    online: "Online",
    unstable: "Unstable",
    offline: "Offline",
    unknown: "No data yet"
};

const PILL_CLASS = {
    operational: "operational",
    unstable: "unstable",
    problem: "problem",
    online: "operational",
    offline: "problem",
    unknown: "unknown"
};

const SEVERITY_ICONS = {
    info: "✓",
    warning: "!",
    critical: "✕"
};


/* UPDATE TIME */

function updateTime(isoTime) {

    const timeElement = document.getElementById("updateTime");

    if (!timeElement) {
        return;
    }

    const when = isoTime ? new Date(isoTime) : new Date();

    timeElement.textContent = when.toLocaleTimeString([], {
        hour: "2-digit",
        minute: "2-digit"
    });

}


/* REQUEST HELPER */

async function requestJson(url, method) {

    const response = await fetch(url, {
        method: method,
        cache: "no-store"
    });

    let data = null;

    try {
        data = await response.json();
    } catch (error) {
        data = null;
    }

    if (!response.ok || !data || data.error) {
        throw new Error(
            (data && data.error) || "The server could not complete the request."
        );
    }

    return data;

}


/* RENDER STATUS */

function overallStateClass(overall) {

    if (overall === "PROBLEM DETECTED") {
        return "state-problem";
    }

    if (overall === "UNSTABLE") {
        return "state-unstable";
    }

    return "";

}

function buildAdvisoryCard(severity, title, message) {

    const card = document.createElement("div");
    card.className = "advisory-card severity-" + severity;

    const icon = document.createElement("div");
    icon.className = "advisory-icon";
    icon.textContent = SEVERITY_ICONS[severity] || "•";

    const body = document.createElement("div");

    const heading = document.createElement("h3");
    heading.textContent = title;

    const text = document.createElement("p");
    text.textContent = message;

    body.appendChild(heading);
    body.appendChild(text);

    card.appendChild(icon);
    card.appendChild(body);

    return card;

}

function renderAdvisories(advisories) {

    const list = document.getElementById("advisoryList");

    if (!list) {
        return;
    }

    list.textContent = "";

    if (advisories.length === 0) {
        list.appendChild(buildAdvisoryCard(
            "info",
            "No active advisories",
            "There are no network advisories at the moment."
        ));
        return;
    }

    advisories.forEach(function (advisory) {
        list.appendChild(buildAdvisoryCard(
            advisory.severity,
            advisory.title,
            advisory.message
        ));
    });

}

function renderSnapshot(snapshot) {

    const overall = document.getElementById("overallStatus");

    if (overall) {
        overall.textContent = snapshot.overall_status;
        overall.className = "overall-status " + overallStateClass(snapshot.overall_status);
    }

    const hero = document.getElementById("heroText");

    if (hero) {
        hero.textContent = snapshot.overall_status === "NETWORK NORMAL"
            ? "The monitored network areas are currently operating normally."
            : "Some monitored network areas need attention.";
    }

    document.querySelectorAll("[data-building]").forEach(function (card) {

        const building = snapshot.buildings.find(function (item) {
            return item.code === card.dataset.building;
        });

        if (!building) {
            return;
        }

        const percentage = card.querySelector(".percentage");
        const pill = card.querySelector(".status-pill");
        const pillClass = PILL_CLASS[building.status] || "unknown";

        if (percentage) {
            percentage.textContent = String(Number(building.uptime_percent)) + "%";
            percentage.className = "percentage" + (pillClass === "operational" ? "" : " " + pillClass);
        }

        if (pill) {
            pill.className = "status-pill " + pillClass;
            pill.textContent = BUILDING_LABELS[building.status] || "Unknown";
        }

    });

    const devicesById = {};

    snapshot.devices.forEach(function (device) {
        devicesById[device.id] = device;
    });

    document.querySelectorAll("[data-device-id]").forEach(function (card) {

        const device = devicesById[card.dataset.deviceId];

        if (!device) {
            return;
        }

        const statusElement = card.querySelector('[data-role="status"]');
        const latencyElement = card.querySelector('[data-role="latency"]');

        if (statusElement) {
            statusElement.textContent = DEVICE_LABELS[device.status] || "Unknown";
            statusElement.className = "status-text " + device.status;
        }

        if (latencyElement) {
            latencyElement.textContent = device.latency_ms === null
                ? "—"
                : device.latency_ms + " ms";
        }

    });

    renderAdvisories(snapshot.advisories || []);

    updateTime(snapshot.updated_at);

}


/* LOAD SAVED STATUS (read only, no device checks) */

async function loadStatus() {

    try {
        const snapshot = await requestJson(STATUS_URL, "GET");
        renderSnapshot(snapshot);
    } catch (error) {
        console.error("Status update failed:", error);
    }

}


/* RUN A DEVICE SCAN, THEN SHOW THE RESULTS */

async function runScan() {

    const data = await requestJson(SCAN_URL, "POST");
    renderSnapshot(data.snapshot);
    return data;

}


/* REFRESH NETWORK */

async function refreshNetwork() {

    const status = document.getElementById("overallStatus");

    if (!status) {
        return;
    }

    status.textContent = "CHECKING NETWORK...";
    status.className = "overall-status";

    try {
        await runScan();
    } catch (error) {
        status.textContent = "STATUS UNAVAILABLE";
        alert("Network check failed: " + error.message);
        loadStatus();
    }

}


/* GENERAL MESSAGE */

function showMessage(message) {

    alert(message);

}


/* TROUBLESHOOTING GUIDE
   Steps come from the database (see index.php). */

function showGuide(type) {

    const guideBox = document.getElementById("guideBox");
    const steps = (window.ERCIHS_GUIDES || {})[type];

    if (!guideBox || !steps) {
        return;
    }

    guideBox.textContent = "";

    const title = document.createElement("strong");
    title.textContent = type + " Troubleshooting";

    guideBox.appendChild(title);
    guideBox.appendChild(document.createElement("br"));
    guideBox.appendChild(document.createElement("br"));

    steps.forEach(function (instruction, index) {

        guideBox.appendChild(document.createTextNode((index + 1) + ". " + instruction));
        guideBox.appendChild(document.createElement("br"));

    });

}


/* CONTACT IT */

function contactIT() {

    alert(
        "Network problem report:\n\n" +
        "Please contact the school's IT or network personnel."
    );

}


/* NETWORK SENSOR */

async function scanNetwork() {

    const scanStatus = document.getElementById("scanStatus");
    const scanMessage = document.getElementById("scanMessage");

    if (!scanStatus || !scanMessage) {
        return;
    }

    scanStatus.textContent = "Scanning...";
    scanMessage.textContent = "Checking monitored network devices...";

    try {
        const data = await runScan();
        scanStatus.textContent = "Network Scan Complete";
        scanMessage.textContent = data.message;
    } catch (error) {
        scanStatus.textContent = "Scan Failed";
        scanMessage.textContent = error.message;
    }

}


/* PAGE LOADED */

document.addEventListener("DOMContentLoaded", function () {

    loadStatus();

    setInterval(loadStatus, POLL_INTERVAL_MS);

    console.log("ERCIHS Network Monitoring System loaded.");

});
