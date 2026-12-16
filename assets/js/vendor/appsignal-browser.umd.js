"use strict";
var AppsignalBrowser = (() => {
  var __defProp = Object.defineProperty;
  var __getOwnPropDesc = Object.getOwnPropertyDescriptor;
  var __getOwnPropNames = Object.getOwnPropertyNames;
  var __hasOwnProp = Object.prototype.hasOwnProperty;
  var __defNormalProp = (obj, key, value) => key in obj ? __defProp(obj, key, { enumerable: true, configurable: true, writable: true, value }) : obj[key] = value;
  var __export = (target, all) => {
    for (var name in all)
      __defProp(target, name, { get: all[name], enumerable: true });
  };
  var __copyProps = (to, from, except, desc) => {
    if (from && typeof from === "object" || typeof from === "function") {
      for (let key of __getOwnPropNames(from))
        if (!__hasOwnProp.call(to, key) && key !== except)
          __defProp(to, key, { get: () => from[key], enumerable: !(desc = __getOwnPropDesc(from, key)) || desc.enumerable });
    }
    return to;
  };
  var __toCommonJS = (mod) => __copyProps(__defProp({}, "__esModule", { value: true }), mod);
  var __publicField = (obj, key, value) => __defNormalProp(obj, typeof key !== "symbol" ? key + "" : key, value);

  // src/index.ts
  var index_exports = {};
  __export(index_exports, {
    addBreadcrumb: () => addBreadcrumb2,
    captureError: () => captureError,
    clearTags: () => clearTags2,
    clearUser: () => clearUser2,
    destroy: () => destroy,
    endSession: () => endSession2,
    flush: () => flush,
    init: () => init,
    setRouteTemplate: () => setRouteTemplate2,
    setTags: () => setTags2,
    setUser: () => setUser2
  });

  // src/types.ts
  var DEFAULT_SERVICE_NAME = "Browser";
  var DEFAULT_CONFIG = {
    serviceName: DEFAULT_SERVICE_NAME,
    errors: { enabled: true, sampleRate: 1 },
    breadcrumbs: {
      network: true,
      console: true,
      clicks: true,
      longTasks: true,
      scrollDepth: true
    },
    session: { enabled: false, inactivityTimeoutMs: 18e5 },
    privacy: {
      queryParamsAllowlist: [],
      redactPaths: [],
      networkBlocklist: [],
      dom: { maskText: [], blockElement: [] }
    }
  };
  function resolveConfig(input) {
    const d = DEFAULT_CONFIG;
    return {
      serviceName: input.serviceName?.trim() || d.serviceName,
      errors: { ...d.errors, ...input.errors },
      breadcrumbs: { ...d.breadcrumbs, ...input.breadcrumbs },
      session: { ...d.session, ...input.session },
      privacy: {
        queryParamsAllowlist: input.privacy?.queryParamsAllowlist ?? d.privacy.queryParamsAllowlist,
        redactPaths: input.privacy?.redactPaths ?? d.privacy.redactPaths,
        networkBlocklist: input.privacy?.networkBlocklist ?? d.privacy.networkBlocklist,
        dom: { ...d.privacy.dom, ...input.privacy?.dom }
      }
    };
  }

  // src/utils.ts
  var fallback = {
    local: /* @__PURE__ */ new Map(),
    session: /* @__PURE__ */ new Map()
  };
  function resolveArea(area) {
    try {
      return (area === "local" ? localStorage : sessionStorage) ?? null;
    } catch {
      return null;
    }
  }
  var storage = {
    // The memory map answers first. It holds a key only after a write to the
    // real area failed, which makes it the newer value of the two.
    getString(area, key) {
      const remembered = fallback[area].get(key);
      if (remembered !== void 0) return remembered;
      const store = resolveArea(area);
      if (!store) return null;
      try {
        return store.getItem(key);
      } catch {
        return null;
      }
    },
    setString(area, key, value) {
      const store = resolveArea(area);
      if (store) {
        try {
          store.setItem(key, value);
          fallback[area].delete(key);
          return;
        } catch {
        }
      }
      fallback[area].set(key, value);
    },
    remove(area, key) {
      fallback[area].delete(key);
      const store = resolveArea(area);
      if (!store) return;
      try {
        store.removeItem(key);
      } catch {
      }
    },
    getJSON(area, key) {
      const raw = storage.getString(area, key);
      if (!raw) return null;
      try {
        return JSON.parse(raw);
      } catch {
        return null;
      }
    },
    setJSON(area, key, value) {
      try {
        storage.setString(area, key, JSON.stringify(value));
      } catch {
      }
    }
  };
  var MAX_JSON_DEPTH = 4;
  var MAX_JSON_ENTRIES = 50;
  var MAX_JSON_NODES = 1e3;
  var ERROR_TAGS = ["[object Error]", "[object DOMException]"];
  function pruneForJson(value) {
    return copyValue(value, 0, [], { left: MAX_JSON_NODES });
  }
  function isPlainObject(object) {
    const prototype = Object.getPrototypeOf(object);
    return prototype === null || Object.getPrototypeOf(prototype) === null;
  }
  function classMarker(object) {
    const name = object.constructor?.name;
    return `[${typeof name === "string" && name ? name : "Object"}]`;
  }
  function isError(object) {
    return object instanceof Error || ERROR_TAGS.includes(Object.prototype.toString.call(object));
  }
  function copyValue(value, depth, ancestors, budget) {
    if (budget.left <= 0) return "[Truncated]";
    budget.left--;
    if (value === null) return null;
    const type = typeof value;
    if (type === "string" || type === "number" || type === "boolean") return value;
    if (type === "bigint") return String(value);
    if (type !== "object") return void 0;
    const object = value;
    if (ancestors.includes(object)) return "[Circular]";
    ancestors.push(object);
    try {
      if (depth >= MAX_JSON_DEPTH) return Array.isArray(object) ? "[Array]" : "[Object]";
      const isData = Array.isArray(object) || isPlainObject(object);
      const error = !isData && isError(object) ? errorLike(object) : void 0;
      if (error) return { name: error.name, message: error.message };
      const toJSON = object.toJSON;
      if (typeof toJSON === "function") {
        return copyValue(toJSON.call(object), depth + 1, ancestors, budget);
      }
      if (Array.isArray(object)) {
        return object.slice(0, MAX_JSON_ENTRIES).map((entry) => copyValue(entry, depth + 1, ancestors, budget));
      }
      if (!isData) return classMarker(object);
      const copy = {};
      let entries = 0;
      for (const key of Object.keys(object)) {
        if (entries >= MAX_JSON_ENTRIES) break;
        let entry;
        try {
          entry = object[key];
        } catch {
          continue;
        }
        const safe = copyValue(entry, depth + 1, ancestors, budget);
        if (safe === void 0) continue;
        copy[key] = safe;
        entries++;
      }
      return copy;
    } catch {
      return "[Unserializable]";
    } finally {
      ancestors.pop();
    }
  }
  function pruneRecordForJson(value) {
    const safe = pruneForJson(value);
    if (safe !== null && typeof safe === "object" && !Array.isArray(safe)) {
      return safe;
    }
    return safe === void 0 ? {} : { value: safe };
  }
  var isWritingOwnLogLine = false;
  function isOwnLogLine() {
    return isWritingOwnLogLine;
  }
  function logError(message, error) {
    const wasWritingOwnLogLine = isWritingOwnLogLine;
    try {
      const target = globalThis.console;
      const logger = target?.error;
      if (typeof logger === "function") {
        isWritingOwnLogLine = true;
        logger.call(target, `[appsignal] ${message}`, error);
      }
    } catch {
    } finally {
      isWritingOwnLogLine = wasWritingOwnLogLine;
    }
  }
  function attemptCleanup(name, fn) {
    try {
      fn();
      return true;
    } catch (error) {
      logError(`${name} cleanup failed`, error);
      return false;
    }
  }
  function applyHook(hook, value, onThrow) {
    if (!hook) return value;
    try {
      return hook(value);
    } catch (error) {
      return onThrow(value, error);
    }
  }
  function safeUrl(url) {
    try {
      return new URL(url, location.origin);
    } catch {
      return null;
    }
  }
  function stripTrailingSlash(path) {
    return path.length > 1 ? path.replace(/\/+$/, "") || "/" : path;
  }
  function stripHashRouteTrailingSlash(hashRoute) {
    const queryStart = hashRoute.indexOf("?");
    return queryStart === -1 ? stripTrailingSlash(hashRoute) : stripTrailingSlash(hashRoute.slice(0, queryStart)) + hashRoute.slice(queryStart);
  }
  var pathRules = [];
  var PORT = /:\d+$/;
  function isValidHost(host) {
    const name = host.replace(PORT, "").toLowerCase();
    return !host.includes("*") && (name.includes(".") || name === "localhost" || name.startsWith("["));
  }
  function isValidSegment(segment, isLast) {
    if (segment === "" || segment === ":") return false;
    if (segment === "**") return isLast;
    return segment === "*" || !segment.includes("*");
  }
  function compilePathRule(pattern) {
    if (typeof pattern !== "string") return null;
    const slash = pattern.indexOf("/");
    if (slash === -1 || slash > 0 && !isValidHost(pattern.slice(0, slash))) return null;
    const route = stripTrailingSlash(pattern.slice(slash));
    const segments = route.split("/").slice(1);
    const isValid = segments.every((segment, index) => isValidSegment(segment, index === segments.length - 1));
    if (!isValid) return null;
    return { host: slash === 0 ? null : pattern.slice(0, slash).toLowerCase(), segments, route };
  }
  function setPathRedactions(patterns) {
    pathRules = [];
    if (!Array.isArray(patterns)) {
      logError("redactPaths: expected an array of patterns");
      return;
    }
    for (const pattern of patterns) {
      const rule = compilePathRule(pattern);
      if (rule) {
        pathRules.push(rule);
      } else {
        logError(`redactPaths: skipped the invalid pattern "${String(pattern)}"`);
      }
    }
  }
  function decodeSegment(part) {
    try {
      return decodeURIComponent(part);
    } catch {
      return part;
    }
  }
  function redactSegments(rule, parts) {
    const isOpenEnded = rule.segments[rule.segments.length - 1] === "**";
    const fixedCount = isOpenEnded ? rule.segments.length - 1 : rule.segments.length;
    if (isOpenEnded ? parts.length < fixedCount : parts.length !== fixedCount) return null;
    const redacted = [...parts];
    for (let index = 0; index < fixedCount; index++) {
      const segment = rule.segments[index];
      const part = parts[index];
      if (part === "") return null;
      if (segment.startsWith(":")) {
        redacted[index] = segment;
      } else if (segment !== "*" && segment !== part && segment !== decodeSegment(part)) {
        return null;
      }
    }
    return redacted;
  }
  function isHostMatch(rule, host) {
    if (rule.host === null || rule.host === host) return true;
    if (!PORT.test(rule.host)) return rule.host === host.replace(PORT, "");
    return !PORT.test(host) && rule.host.replace(/:(80|443)$/, "") === host;
  }
  function matchPathRule(host, path) {
    if (pathRules.length === 0 || !path.startsWith("/")) return null;
    const trimmed = stripTrailingSlash(path);
    const trailingSlashes = path.slice(trimmed.length);
    const parts = trimmed.split("/").slice(1);
    for (const rule of pathRules) {
      if (!isHostMatch(rule, host)) continue;
      const redacted = redactSegments(rule, parts);
      if (redacted) {
        return { path: `/${redacted.join("/")}${trailingSlashes}`, route: rule.route };
      }
    }
    return null;
  }
  function redactPath(host, path) {
    return matchPathRule(host, path)?.path ?? path;
  }
  function redactedPageRoute() {
    return matchPathRule(location.host, location.pathname)?.route ?? null;
  }
  function redactHashRoute(host, hash) {
    const prefix = hash.startsWith("!") ? "!" : "";
    const route = hash.slice(prefix.length);
    const queryStart = route.indexOf("?");
    const path = queryStart === -1 ? route : route.slice(0, queryStart);
    return prefix + redactPath(host, path) + route.slice(path.length);
  }
  function scrubUrl(url, allowlist3) {
    if (!url) return url;
    try {
      const parsed = new URL(url, location.origin);
      const isAllowed = (key) => allowlist3.some((p2) => globMatch(p2, key));
      const filterParams = (params) => {
        const kept = new URLSearchParams();
        for (const [k, v2] of params) {
          if (isAllowed(k)) kept.append(k, v2);
        }
        return kept.toString();
      };
      const qs = filterParams(parsed.searchParams);
      const rawHash = parsed.hash.slice(1);
      let hashOut = "";
      if (rawHash) {
        if (rawHash.startsWith("/") || rawHash.startsWith("!/")) {
          hashOut = `#${redactHashRoute(parsed.host, rawHash)}`;
        } else if (!rawHash.includes("=")) {
          hashOut = `#${rawHash}`;
        } else {
          const queryStart = rawHash.indexOf("?");
          const isRouteWithQuery = queryStart !== -1 && queryStart < rawHash.indexOf("=");
          const route = isRouteWithQuery ? rawHash.slice(0, queryStart) : "";
          const query = isRouteWithQuery ? rawHash.slice(queryStart + 1) : rawHash;
          const scrubbed = filterParams(new URLSearchParams(query));
          const fragment = route + (isRouteWithQuery && scrubbed ? "?" : "") + scrubbed;
          hashOut = fragment ? `#${fragment}` : "";
        }
      }
      return parsed.origin + redactPath(parsed.host, parsed.pathname) + (qs ? `?${qs}` : "") + hashOut;
    } catch {
      return url;
    }
  }
  function scrubPageUrl(url, allowlist3) {
    const scrubbed = scrubUrl(url, allowlist3);
    const parsed = scrubbed ? safeUrl(scrubbed) : null;
    if (!parsed) return scrubbed;
    const hashRoute = parsed.hash.slice(1);
    const hash = hashRoute.startsWith("/") ? `#${stripHashRouteTrailingSlash(hashRoute)}` : parsed.hash;
    return parsed.origin + stripTrailingSlash(parsed.pathname) + parsed.search + hash;
  }
  function matchesUrl(pattern, url) {
    const slash = pattern.indexOf("/");
    const hostPattern = slash === -1 ? pattern : pattern.slice(0, slash);
    return globMatch(hostPattern, url.host) && globMatch(pattern, url.host + url.pathname);
  }
  function globMatch(pattern, input) {
    const regex = pattern.replace(/[.+^${}()|[\]\\]/g, "\\$&").replace(/\*\*/g, "\u2051").replace(/\*/g, "[^/]*").replace(/⁑/g, ".*");
    return new RegExp(`^${regex}$`).test(input);
  }
  function randomBytes(numBytes) {
    const bytes = new Uint8Array(numBytes);
    try {
      crypto.getRandomValues(bytes);
    } catch {
      for (let i2 = 0; i2 < numBytes; i2++) {
        bytes[i2] = Math.floor(Math.random() * 256);
      }
    }
    return bytes;
  }
  function toHex(bytes) {
    return Array.from(bytes, (b) => b.toString(16).padStart(2, "0")).join("");
  }
  function uuidv4() {
    const bytes = randomBytes(16);
    bytes[6] = bytes[6] & 15 | 64;
    bytes[8] = bytes[8] & 63 | 128;
    return formatUuid(bytes);
  }
  function formatUuid(bytes) {
    const hex = toHex(bytes);
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
  }
  function uuidv7() {
    const ts = Date.now();
    const bytes = randomBytes(16);
    bytes[0] = ts / 1099511627776 & 255;
    bytes[1] = ts / 4294967296 & 255;
    bytes[2] = ts / 16777216 & 255;
    bytes[3] = ts / 65536 & 255;
    bytes[4] = ts / 256 & 255;
    bytes[5] = ts & 255;
    bytes[6] = bytes[6] & 15 | 112;
    bytes[8] = bytes[8] & 63 | 128;
    return formatUuid(bytes);
  }
  function errorLike(value) {
    if (value instanceof Error) {
      return {
        name: value.name,
        message: value.message,
        stack: typeof value.stack === "string" ? value.stack : void 0
      };
    }
    if (typeof value !== "object" || value === null) return void 0;
    const { name, message, stack } = value;
    if (typeof name !== "string" || typeof message !== "string") return void 0;
    return { name, message, stack: typeof stack === "string" ? stack : void 0 };
  }
  function timeOrigin() {
    const origin = performance.timeOrigin;
    if (typeof origin === "number" && !Number.isNaN(origin)) return origin;
    return Date.now() - performance.now();
  }

  // src/lifecycle.ts
  var visListeners = [];
  var pageHideListeners = [];
  var connectivityListeners = [];
  var installed = false;
  var visHandler = null;
  var pageHideHandler = null;
  var onlineHandler = null;
  var offlineHandler = null;
  function onVisibilityChange(fn) {
    visListeners.push(fn);
    ensureInstalled();
    return () => {
      const i2 = visListeners.indexOf(fn);
      if (i2 >= 0) visListeners.splice(i2, 1);
    };
  }
  function onPageHide(fn) {
    pageHideListeners.push(fn);
    ensureInstalled();
    return () => {
      const i2 = pageHideListeners.indexOf(fn);
      if (i2 >= 0) pageHideListeners.splice(i2, 1);
    };
  }
  function onConnectivityChange(fn) {
    connectivityListeners.push(fn);
    ensureInstalled();
    return () => {
      const i2 = connectivityListeners.indexOf(fn);
      if (i2 >= 0) connectivityListeners.splice(i2, 1);
    };
  }
  function ensureInstalled() {
    if (installed) return;
    installed = true;
    visHandler = () => {
      const state = document.visibilityState;
      for (const l2 of visListeners) {
        try {
          l2(state);
        } catch {
        }
      }
    };
    document.addEventListener("visibilitychange", visHandler);
    pageHideHandler = (e2) => {
      for (const l2 of pageHideListeners) {
        try {
          l2(e2.persisted);
        } catch {
        }
      }
    };
    window.addEventListener("pagehide", pageHideHandler);
    const notifyConnectivity = (state) => () => {
      for (const l2 of connectivityListeners) {
        try {
          l2(state);
        } catch {
        }
      }
    };
    onlineHandler = notifyConnectivity("online");
    offlineHandler = notifyConnectivity("offline");
    window.addEventListener("online", onlineHandler);
    window.addEventListener("offline", offlineHandler);
  }
  function destroyLifecycle() {
    if (!installed) return;
    visListeners = [];
    pageHideListeners = [];
    connectivityListeners = [];
    if (visHandler) {
      const handler = visHandler;
      if (attemptCleanup("visibility listener", () => document.removeEventListener("visibilitychange", handler))) {
        visHandler = null;
      }
    }
    if (pageHideHandler) {
      const handler = pageHideHandler;
      if (attemptCleanup("pagehide listener", () => window.removeEventListener("pagehide", handler))) {
        pageHideHandler = null;
      }
    }
    if (onlineHandler) {
      const handler = onlineHandler;
      if (attemptCleanup("online listener", () => window.removeEventListener("online", handler))) {
        onlineHandler = null;
      }
    }
    if (offlineHandler) {
      const handler = offlineHandler;
      if (attemptCleanup("offline listener", () => window.removeEventListener("offline", handler))) {
        offlineHandler = null;
      }
    }
    installed = visHandler !== null || pageHideHandler !== null || onlineHandler !== null || offlineHandler !== null;
  }

  // src/session.ts
  var SESSION_KEY = "appsignal_session_id";
  var ANON_KEY = "appsignal_anonymous_id";
  var LAST_ACTIVITY_KEY = "appsignal_last_activity";
  var TAB_KEY = "appsignal_tab_id";
  var TAB_CHANNEL = "appsignal_tab_collision";
  var tabInstanceTag = uuidv4();
  var tabChannel = null;
  var tabChannelHandler = null;
  var currentSessionId = null;
  var currentUser = null;
  var currentTags = {};
  var inactivityTimeoutMs = 18e5;
  var activityTimer = null;
  var lastActivityMs = 0;
  var queryParamsAllowlist = [];
  var activityTrackingStarted = false;
  function initSession(timeoutMs, allowlist3 = []) {
    inactivityTimeoutMs = timeoutMs;
    queryParamsAllowlist = allowlist3;
    ensureAnonymousId();
    ensureTabId();
    restoreOrCreateSession();
    restoreUser();
    restoreTags();
    if (!activityTrackingStarted) {
      startActivityTracking();
      activityTrackingStarted = true;
    }
  }
  function ensureTabId() {
    if (!storage.getString("session", TAB_KEY)) {
      storage.setString("session", TAB_KEY, uuidv7());
    }
    startTabCollisionWatch();
  }
  function startTabCollisionWatch() {
    if (typeof BroadcastChannel === "undefined") return;
    if (tabChannel) return;
    try {
      tabChannel = new BroadcastChannel(TAB_CHANNEL);
      tabChannelHandler = (e2) => {
        const msg = e2.data;
        if (!msg?.tabId || !msg.tag) return;
        const myId = getTabId();
        if (msg.tabId !== myId || msg.tag === tabInstanceTag) return;
        if (tabInstanceTag > msg.tag) {
          const fresh = uuidv7();
          storage.setString("session", TAB_KEY, fresh);
          tabChannel?.postMessage({ tabId: fresh, tag: tabInstanceTag });
        }
      };
      tabChannel.addEventListener("message", tabChannelHandler);
      tabChannel.postMessage({ tabId: getTabId(), tag: tabInstanceTag });
    } catch {
    }
  }
  function getTabId() {
    return storage.getString("session", TAB_KEY) || "";
  }
  function ensureAnonymousId() {
    if (!storage.getString("local", ANON_KEY)) {
      storage.setString("local", ANON_KEY, uuidv4());
    }
  }
  function restoreOrCreateSession() {
    const stored = storage.getString("local", SESSION_KEY);
    lastActivityMs = Number(storage.getString("local", LAST_ACTIVITY_KEY) || "0");
    const now = Date.now();
    if (stored && now - lastActivityMs < inactivityTimeoutMs) {
      currentSessionId = stored;
    } else {
      newSession();
    }
    touchActivity();
  }
  function newSession() {
    currentSessionId = uuidv7();
    storage.setString("local", SESSION_KEY, currentSessionId);
    lastActivityMs = Date.now();
    storage.setString("local", LAST_ACTIVITY_KEY, String(lastActivityMs));
    resetInactivityTimer();
  }
  function getSessionId() {
    if (!currentSessionId) {
      restoreOrCreateSession();
    }
    const stored = Number(storage.getString("local", LAST_ACTIVITY_KEY) || "0");
    if (stored > lastActivityMs) lastActivityMs = stored;
    if (isInactive()) newSession();
    return currentSessionId;
  }
  function isInactive() {
    if (lastActivityMs <= 0) return false;
    const elapsed = Date.now() - lastActivityMs;
    return elapsed >= inactivityTimeoutMs || elapsed < 0;
  }
  function getAnonymousId() {
    return storage.getString("local", ANON_KEY) || "";
  }
  var USER_KEY = "appsignal_user";
  var TAGS_KEY = "appsignal_tags";
  var MAX_TAGS = 32;
  function setUser(user) {
    currentUser = user;
    storage.setJSON("local", USER_KEY, user);
  }
  function clearUser() {
    currentUser = null;
    storage.remove("local", USER_KEY);
  }
  function restoreUser() {
    if (currentUser) return;
    const stored = storage.getJSON("local", USER_KEY);
    if (stored) currentUser = stored;
  }
  function setTags(tags) {
    const merged = { ...currentTags };
    for (const [key, value] of Object.entries(tags)) {
      if (value == null || value === "") delete merged[key];
      else merged[key] = String(value);
    }
    currentTags = capTags(merged);
    storage.setJSON("local", TAGS_KEY, currentTags);
  }
  function clearTags() {
    currentTags = {};
    storage.remove("local", TAGS_KEY);
  }
  function getTags() {
    return currentTags;
  }
  function restoreTags() {
    currentTags = sanitizeTags(storage.getJSON("local", TAGS_KEY));
  }
  function sanitizeTags(value) {
    if (!value || typeof value !== "object" || Array.isArray(value)) return {};
    const clean = {};
    for (const [key, v2] of Object.entries(value)) {
      if (v2 != null && v2 !== "") clean[key] = String(v2);
    }
    return capTags(clean);
  }
  function capTags(tags) {
    const entries = Object.entries(tags);
    if (entries.length <= MAX_TAGS) return tags;
    return Object.fromEntries(entries.slice(-MAX_TAGS));
  }
  function endSession() {
    currentSessionId = null;
    currentUser = null;
    currentTags = {};
    lastActivityMs = 0;
    storage.remove("local", SESSION_KEY);
    storage.remove("local", LAST_ACTIVITY_KEY);
    storage.remove("local", USER_KEY);
    storage.remove("local", TAGS_KEY);
    clearActivityTimer();
  }
  function touchActivity() {
    if (isInactive()) newSession();
    const now = Date.now();
    lastActivityMs = now;
    storage.setString("local", LAST_ACTIVITY_KEY, String(now));
    resetInactivityTimer();
  }
  function clearActivityTimer() {
    if (activityTimer) {
      clearTimeout(activityTimer);
      activityTimer = null;
    }
  }
  function resetInactivityTimer() {
    clearActivityTimer();
    activityTimer = setTimeout(() => {
      currentSessionId = null;
    }, inactivityTimeoutMs);
  }
  var activityHandler = null;
  var unsubVisibility = null;
  var storageHandler = null;
  var ACTIVITY_EVENTS = ["click", "keydown", "scroll"];
  function startActivityTracking() {
    activityHandler = () => touchActivity();
    for (const event of ACTIVITY_EVENTS) {
      document.addEventListener(event, activityHandler, {
        passive: true,
        capture: true
      });
    }
    unsubVisibility = onVisibilityChange((state) => {
      if (state === "hidden") {
        currentSessionId = null;
      } else if (state === "visible") {
        lastActivityMs = Number(storage.getString("local", LAST_ACTIVITY_KEY) || "0");
        if (Date.now() - lastActivityMs >= inactivityTimeoutMs) {
          currentSessionId = null;
          storage.remove("local", SESSION_KEY);
        }
      }
    });
    storageHandler = (e2) => {
      if (e2.key === SESSION_KEY) {
        currentSessionId = e2.newValue;
      } else if (e2.key === LAST_ACTIVITY_KEY) {
        const v2 = Number(e2.newValue || "0");
        if (v2 > lastActivityMs) lastActivityMs = v2;
      } else if (e2.key === USER_KEY) {
        try {
          currentUser = e2.newValue ? JSON.parse(e2.newValue) : null;
        } catch {
        }
      } else if (e2.key === TAGS_KEY) {
        try {
          currentTags = e2.newValue ? sanitizeTags(JSON.parse(e2.newValue)) : {};
        } catch {
        }
      }
    };
    window.addEventListener("storage", storageHandler);
  }
  function stopSessionTracking() {
    if (activityHandler) {
      const handler = activityHandler;
      activityHandler = null;
      for (const event of ACTIVITY_EVENTS) {
        attemptCleanup("activity listener", () => document.removeEventListener(event, handler, { capture: true }));
      }
    }
    if (unsubVisibility) {
      const unsubscribe = unsubVisibility;
      unsubVisibility = null;
      attemptCleanup("visibility subscription", unsubscribe);
    }
    if (storageHandler) {
      const handler = storageHandler;
      storageHandler = null;
      attemptCleanup("storage listener", () => window.removeEventListener("storage", handler));
    }
    if (tabChannel) {
      const channel = tabChannel;
      tabChannel = null;
      if (tabChannelHandler) {
        const handler = tabChannelHandler;
        tabChannelHandler = null;
        attemptCleanup("tab channel listener", () => channel.removeEventListener("message", handler));
      }
      attemptCleanup("tab channel", () => channel.close());
    }
    clearActivityTimer();
    activityTrackingStarted = false;
    staticContextFields = null;
  }
  var staticContextFields = null;
  function getStaticContextFields() {
    if (staticContextFields) return staticContextFields;
    const fields = {
      referrer: document.referrer,
      user_agent: navigator.userAgent,
      screen_width: screen.width,
      screen_height: screen.height,
      language: navigator.language,
      timezone: Intl.DateTimeFormat().resolvedOptions().timeZone
    };
    const nav = navigator;
    if (typeof nav.deviceMemory === "number") {
      fields.device_memory = nav.deviceMemory;
    }
    staticContextFields = fields;
    return fields;
  }
  function getSessionContext() {
    const stat = getStaticContextFields();
    const ctx = {
      session_id: getSessionId(),
      tab_id: getTabId(),
      anonymous_id: getAnonymousId(),
      page_url: scrubPageUrl(location.href, queryParamsAllowlist),
      referrer: scrubUrl(stat.referrer, queryParamsAllowlist),
      user_agent: stat.user_agent,
      screen_width: stat.screen_width,
      screen_height: stat.screen_height,
      // Viewport changes on resize and orientation change; read live.
      viewport_width: window.innerWidth,
      viewport_height: window.innerHeight,
      language: stat.language,
      timezone: stat.timezone
    };
    if (stat.device_memory !== void 0) ctx.device_memory = stat.device_memory;
    const nav = navigator;
    const conn = nav.connection;
    if (conn?.effectiveType) {
      ctx.connection_type = conn.effectiveType;
    }
    if (currentUser) {
      if (currentUser.id) ctx.user_id = currentUser.id;
      if (currentUser.email) ctx.user_email = currentUser.email;
      if (currentUser.name) ctx.user_name = currentUser.name;
    }
    return ctx;
  }

  // src/ring-buffer.ts
  var RingBuffer = class {
    constructor(capacity) {
      this.head = 0;
      this.size = 0;
      this.capacity = capacity;
      this.items = new Array(capacity);
    }
    push(item) {
      if (this.size < this.capacity) {
        this.items[(this.head + this.size) % this.capacity] = item;
        this.size++;
      } else {
        this.items[this.head] = item;
        this.head = (this.head + 1) % this.capacity;
      }
    }
    snapshot() {
      const result = new Array(this.size);
      for (let i2 = 0; i2 < this.size; i2++) {
        result[i2] = this.items[(this.head + i2) % this.capacity];
      }
      return result;
    }
    drain() {
      const result = this.snapshot();
      this.clear();
      return result;
    }
    clear() {
      for (let i2 = 0; i2 < this.capacity; i2++) this.items[i2] = void 0;
      this.head = 0;
      this.size = 0;
    }
    get length() {
      return this.size;
    }
  };

  // src/network-hook.ts
  var beforeListeners = [];
  var afterListeners = [];
  var installed2 = false;
  var underlyingFetch;
  var underlyingXhrOpen;
  var underlyingXhrSend;
  var underlyingXhrAbort;
  var underlyingXhrSetHeader;
  var xhrsToReport = /* @__PURE__ */ new Set();
  var requestFailures = /* @__PURE__ */ new WeakSet();
  function onBeforeRequest(fn) {
    beforeListeners.push(fn);
    return () => {
      const i2 = beforeListeners.indexOf(fn);
      if (i2 >= 0) beforeListeners.splice(i2, 1);
    };
  }
  function onAfterRequest(fn) {
    afterListeners.push(fn);
    return () => {
      const i2 = afterListeners.indexOf(fn);
      if (i2 >= 0) afterListeners.splice(i2, 1);
    };
  }
  function fetchPastHook() {
    return installed2 ? underlyingFetch : window.fetch;
  }
  function isRequestFailure(error) {
    return typeof error === "object" && error !== null && requestFailures.has(error);
  }
  function markRequestFailure(error) {
    if (typeof error === "object" && error !== null) requestFailures.add(error);
  }
  function initNetworkHook() {
    if (installed2) return;
    installed2 = true;
    patchFetch();
    patchXhr();
  }
  function destroyNetworkHook() {
    if (!installed2) return;
    beforeListeners = [];
    afterListeners = [];
    xhrsToReport.clear();
    let restored = true;
    if (underlyingFetch) {
      restored = attemptCleanup("fetch patch", () => {
        window.fetch = underlyingFetch;
      }) && restored;
    }
    if (underlyingXhrOpen) {
      restored = attemptCleanup("xhr open patch", () => {
        XMLHttpRequest.prototype.open = underlyingXhrOpen;
      }) && restored;
    }
    if (underlyingXhrSend) {
      restored = attemptCleanup("xhr send patch", () => {
        XMLHttpRequest.prototype.send = underlyingXhrSend;
      }) && restored;
    }
    if (underlyingXhrSetHeader) {
      restored = attemptCleanup("xhr header patch", () => {
        XMLHttpRequest.prototype.setRequestHeader = underlyingXhrSetHeader;
      }) && restored;
    }
    if (underlyingXhrAbort) {
      restored = attemptCleanup("xhr abort patch", () => {
        XMLHttpRequest.prototype.abort = underlyingXhrAbort;
      }) && restored;
    }
    installed2 = !restored;
  }
  function resolveRequestUrl(url) {
    try {
      return new URL(url, document.baseURI).href;
    } catch {
      return url;
    }
  }
  function isRequest(input) {
    return input instanceof Request || Object.prototype.toString.call(input) === "[object Request]";
  }
  function patchFetch() {
    underlyingFetch = window.fetch.bind(window);
    window.fetch = async function(input, init2) {
      const request = isRequest(input) ? input : void 0;
      const url = resolveRequestUrl(request ? request.url : String(input));
      const method = (init2?.method || (request?.method ?? "GET")).toUpperCase();
      const startTime = Date.now();
      const signal = init2?.signal ?? request?.signal;
      const abortedBeforeSend = Boolean(signal?.aborted);
      let trace;
      let finalInit = init2;
      const mode = init2?.mode ?? request?.mode;
      if (beforeListeners.length > 0 && mode !== "no-cors") {
        let headers;
        try {
          headers = init2?.headers ? new Headers(init2.headers) : new Headers(request?.headers);
        } catch (err) {
          markRequestFailure(err);
          throw err;
        }
        const ctx = { url, method, headers };
        for (const listener of beforeListeners) {
          try {
            listener(ctx);
          } catch {
          }
        }
        trace = ctx.trace;
        finalInit = { ...init2, headers };
      }
      try {
        const response = await underlyingFetch(input, finalInit);
        const result = {
          url,
          method,
          startTime,
          endTime: Date.now(),
          status: response.status,
          error: false,
          response,
          trace
        };
        for (const listener of afterListeners) {
          try {
            listener(result);
          } catch {
          }
        }
        return response;
      } catch (err) {
        const name = err?.name;
        const aborted = abortedBeforeSend || name === "AbortError" || signal?.aborted === true && name !== "TimeoutError";
        if (!aborted) markRequestFailure(err);
        const result = {
          url,
          method,
          startTime,
          endTime: Date.now(),
          error: !aborted,
          timedOut: !aborted && name === "TimeoutError",
          failureReason: err,
          aborted,
          trace
        };
        for (const listener of afterListeners) {
          try {
            listener(result);
          } catch {
          }
        }
        throw err;
      }
    };
  }
  function recordForXhrEvent(xhr) {
    if (xhr._appsignalParked) return xhr._appsignalParked;
    const sending = xhr._appsignalSending;
    if (!sending || xhr.readyState !== XMLHttpRequest.DONE) return null;
    sending.status = xhr.status;
    return sending;
  }
  function completeXhrRecord(xhr, record, failed, timedOut = false) {
    if (record.completed) return;
    record.completed = true;
    if (xhr._appsignalParked === record) xhr._appsignalParked = null;
    if (xhr._appsignalSending === record) xhr._appsignalSending = null;
    if (!xhr._appsignalSending && !xhr._appsignalParked) xhrsToReport.delete(xhr);
    emitXhrReport(xhr, record, failed, timedOut);
  }
  function emitXhrReport(xhr, record, failed, timedOut) {
    const aborted = record.aborted;
    const result = {
      url: record.url,
      method: record.method,
      startTime: record.startTime,
      endTime: Date.now(),
      error: failed && !aborted,
      timedOut: timedOut && !aborted,
      aborted,
      xhr,
      trace: record.trace
    };
    if (!failed) result.status = record.status;
    for (const listener of afterListeners) {
      try {
        listener(result);
      } catch {
      }
    }
  }
  function releaseXhr(xhr, failed, timedOut = false) {
    const record = recordForXhrEvent(xhr);
    if (record) completeXhrRecord(xhr, record, failed, timedOut);
  }
  function watchXhr(xhr) {
    if (xhr._appsignalWatched) return;
    xhr._appsignalWatched = true;
    xhr.addEventListener("readystatechange", () => {
      if (xhr.readyState !== XMLHttpRequest.DONE) return;
      const sending = xhr._appsignalSending;
      if (!sending) return;
      sending.status = xhr.status;
      if (xhr.status === 0 /* NO_RESPONSE */) {
        xhr._appsignalSending = null;
        xhr._appsignalParked = sending;
        return;
      }
      completeXhrRecord(xhr, sending, false);
    });
    xhr.addEventListener("load", () => releaseXhr(xhr, false));
    xhr.addEventListener("error", () => releaseXhr(xhr, true));
    xhr.addEventListener("timeout", () => releaseXhr(xhr, true, true));
    xhr.addEventListener("abort", () => releaseXhr(xhr, true));
  }
  function patchXhr() {
    underlyingXhrOpen = XMLHttpRequest.prototype.open;
    underlyingXhrSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function(method, url, ...rest) {
      const xhr = this;
      const sending = xhr._appsignalSending;
      const parked = xhr._appsignalParked;
      const status = sending && xhr.readyState === XMLHttpRequest.DONE ? xhr.status : void 0;
      const previousHeaders = xhr._appsignalHostHeaders;
      const previousSdkTraceparent = xhr._appsignalSdkTraceparent;
      const previousMethod = xhr._appsignalMethod;
      const previousUrl = xhr._appsignalUrl;
      xhr._appsignalSending = null;
      if (sending && status === 0 /* NO_RESPONSE */) xhr._appsignalParked = sending;
      xhr._appsignalHostHeaders = void 0;
      xhr._appsignalSdkTraceparent = void 0;
      xhr._appsignalMethod = method;
      xhr._appsignalUrl = resolveRequestUrl(typeof url === "string" ? url : url.href);
      watchXhr(xhr);
      try {
        underlyingXhrOpen.call(
          this,
          method,
          url,
          ...rest
        );
      } catch (error) {
        xhr._appsignalSending = sending;
        xhr._appsignalParked = parked;
        xhr._appsignalHostHeaders = previousHeaders;
        xhr._appsignalSdkTraceparent = previousSdkTraceparent;
        xhr._appsignalMethod = previousMethod;
        xhr._appsignalUrl = previousUrl;
        throw error;
      }
      if (sending) {
        sending.status = status;
        if (status === void 0) {
          sending.aborted = true;
          completeXhrRecord(xhr, sending, true);
        } else if (status !== 0 /* NO_RESPONSE */) {
          completeXhrRecord(xhr, sending, false);
        }
      }
    };
    underlyingXhrSetHeader = XMLHttpRequest.prototype.setRequestHeader;
    XMLHttpRequest.prototype.setRequestHeader = function(name, value) {
      const xhr = this;
      const result = underlyingXhrSetHeader.call(this, name, value);
      const headers = xhr._appsignalHostHeaders ?? (xhr._appsignalHostHeaders = /* @__PURE__ */ new Map());
      const key = String(name).toLowerCase();
      const previous = headers.get(key);
      const normalized = String(value).trim();
      headers.set(key, previous === void 0 ? normalized : `${previous}, ${normalized}`);
      return result;
    };
    underlyingXhrAbort = XMLHttpRequest.prototype.abort;
    XMLHttpRequest.prototype.abort = function() {
      const xhr = this;
      const live = xhr._appsignalSending;
      if (live) {
        if (xhr.readyState === XMLHttpRequest.DONE) {
          live.status = xhr.status;
          if (live.status === 0 /* NO_RESPONSE */) {
            xhr._appsignalSending = null;
            xhr._appsignalParked = live;
          } else {
            completeXhrRecord(xhr, live, false);
          }
        } else {
          live.aborted = true;
        }
      }
      return underlyingXhrAbort.call(this);
    };
    XMLHttpRequest.prototype.send = function(body) {
      const xhr = this;
      const url = xhr._appsignalUrl || "";
      const method = (xhr._appsignalMethod || "GET").toUpperCase();
      if (!url) return underlyingXhrSend.call(this, body);
      watchXhr(xhr);
      const previous = xhr._appsignalSending;
      const pending = { url, method, startTime: Date.now(), aborted: false };
      xhr._appsignalSending = pending;
      xhrsToReport.add(xhr);
      const headers = new Headers();
      const hostTraceparent = xhr._appsignalHostHeaders?.get("traceparent") ?? xhr._appsignalSdkTraceparent;
      if (hostTraceparent) headers.set("traceparent", hostTraceparent);
      const ctx = { url, method, headers };
      for (const listener of beforeListeners) {
        try {
          listener(ctx);
        } catch {
        }
      }
      let traceparentApplied = !headers.has("traceparent") || headers.get("traceparent") === hostTraceparent;
      const hostHeaders = xhr._appsignalHostHeaders;
      headers.forEach((value, key) => {
        if (hostHeaders?.has(key.toLowerCase()) || key === "traceparent" && xhr._appsignalSdkTraceparent !== void 0) return;
        try {
          underlyingXhrSetHeader.call(xhr, key, value);
          if (key === "traceparent") {
            traceparentApplied = true;
            xhr._appsignalSdkTraceparent = value;
          }
        } catch {
        }
      });
      if (traceparentApplied) pending.trace = ctx.trace;
      try {
        return underlyingXhrSend.call(this, body);
      } catch (error) {
        xhr._appsignalSending = previous ?? null;
        if (!previous && !xhr._appsignalParked) xhrsToReport.delete(xhr);
        throw error;
      }
    };
  }

  // src/version.ts
  var SDK_VERSION = true ? "1.0.0-beta.12" : "development";

  // src/transport.ts
  var baseEndpoint = "";
  var ingestionKey = "";
  var EVENTS_PATH = "/ingest/browser";
  var ERROR_PATH = "/ingest/browser/errors";
  var BEACON_MAX_BYTES = 64 * 1024;
  var BEACON_CONTENT_TYPE = "text/plain";
  var MAX_PAYLOAD_BYTES = 10 * 1024 * 1024;
  var MAX_RETRIES = 3;
  var BASE_RETRY_MS = 1e3;
  var MAX_QUEUE_BYTES = 32 * 1024 * 1024;
  var retryQueue = [];
  var retryQueueBytes = 0;
  var stopOnlineListener = null;
  var pendingRetries = /* @__PURE__ */ new Set();
  function initTransport(endpoint, key) {
    baseEndpoint = endpoint.replace(/\/$/, "");
    ingestionKey = key;
    stopOnlineListener?.();
    stopOnlineListener = onConnectivityChange((state) => {
      if (state === "online") drainQueue();
    });
  }
  function destroyTransport() {
    if (retryDrainTimer) {
      const timer = retryDrainTimer;
      retryDrainTimer = null;
      attemptCleanup("retry drain timer", () => clearTimeout(timer));
    }
    for (const t2 of pendingRetries) attemptCleanup("retry timer", () => clearTimeout(t2));
    pendingRetries.clear();
    stopOnlineListener?.();
    stopOnlineListener = null;
    retryQueue = [];
    retryQueueBytes = 0;
    baseEndpoint = "";
    ingestionKey = "";
  }
  function urlFor(kind) {
    const path = kind === "error" ? ERROR_PATH : EVENTS_PATH;
    const query = `api_key=${encodeURIComponent(ingestionKey)}&version=${encodeURIComponent(SDK_VERSION)}`;
    return `${baseEndpoint}${path}?${query}`;
  }
  function contentTypeFor(kind) {
    return kind === "error" ? "application/json" : "text/plain";
  }
  function byteSize(body) {
    return new Blob([body]).size;
  }
  function repairHalfPairs(body) {
    return body.replace(/\\\\|\\ud[89a-f][0-9a-f]{2}/gi, (match) => match === "\\\\" ? match : "\\ufffd");
  }
  function serialize(payload) {
    try {
      return repairHalfPairs(JSON.stringify(payload));
    } catch (error) {
      logError("payload could not be serialized; dropped", error);
      return null;
    }
  }
  function sendError(payload) {
    const body = serialize(payload);
    if (typeof document !== "undefined" && document.visibilityState === "hidden") {
      flushOnUnload(body, "error");
      return;
    }
    send(body, "error");
  }
  function sendEvents(payload) {
    send(serialize(payload), "events");
  }
  function sendBeaconEvents(payload) {
    flushOnUnload(serialize(payload), "events");
  }
  function flushOnUnload(body, kind) {
    if (body === null) return;
    if (!navigator.onLine) {
      enqueue(body, kind);
      return;
    }
    if (typeof navigator.sendBeacon !== "function") {
      enqueue(body, kind);
      return;
    }
    if (byteSize(body) > BEACON_MAX_BYTES) {
      if (byteSize(body) <= MAX_PAYLOAD_BYTES) enqueue(body, kind);
      return;
    }
    const blob = new Blob([body], { type: BEACON_CONTENT_TYPE });
    if (!navigator.sendBeacon(urlFor(kind), blob)) enqueue(body, kind);
  }
  function send(body, kind) {
    if (body === null) return;
    if (byteSize(body) > MAX_PAYLOAD_BYTES) return;
    if (!navigator.onLine) {
      enqueue(body, kind);
      return;
    }
    doFetch(body, 0, kind);
  }
  function enqueue(body, kind) {
    const bytes = byteSize(body);
    if (bytes > MAX_QUEUE_BYTES) return;
    while (retryQueue.length > 0 && retryQueueBytes + bytes > MAX_QUEUE_BYTES) {
      const dropped = retryQueue.shift();
      retryQueueBytes -= byteSize(dropped.body);
    }
    retryQueue.push({ body, kind });
    retryQueueBytes += bytes;
    scheduleRetryDrain();
  }
  var RETRY_DRAIN_INTERVAL_MS = 3e4;
  var retryDrainTimer = null;
  function scheduleRetryDrain() {
    if (retryDrainTimer) return;
    retryDrainTimer = setTimeout(() => {
      retryDrainTimer = null;
      if (retryQueue.length === 0) return;
      if (navigator.onLine) drainQueue();
      if (retryQueue.length > 0) scheduleRetryDrain();
    }, RETRY_DRAIN_INTERVAL_MS);
  }
  function drainQueue() {
    const items = retryQueue.splice(0);
    retryQueueBytes = 0;
    for (const item of items) {
      doFetch(item.body, 0, item.kind);
    }
  }
  function retryDelay(attempt, is429) {
    const base = is429 ? 5e3 : BASE_RETRY_MS;
    const delay = base * Math.pow(2, attempt);
    const jitter = delay * 0.2 * Math.random();
    return delay + jitter;
  }
  function doFetch(body, attempt, kind) {
    if (baseEndpoint === "") return;
    fetchPastHook()(urlFor(kind), {
      method: "POST",
      // The default endpoint is the page's own origin, and a same-origin request
      // sends the full page URL as its `Referer`.
      referrerPolicy: "no-referrer",
      headers: { "Content-Type": contentTypeFor(kind) },
      body
    }).then((response) => {
      if (response.ok) return;
      if (response.status === 429 || response.status >= 500) {
        if (attempt < MAX_RETRIES) {
          scheduleRetry(body, attempt + 1, response.status === 429, kind);
        } else {
          enqueue(body, kind);
        }
      }
    }).catch(() => {
      if (!navigator.onLine) {
        enqueue(body, kind);
      } else if (attempt < MAX_RETRIES) {
        scheduleRetry(body, attempt + 1, false, kind);
      } else {
        enqueue(body, kind);
      }
    });
  }
  function scheduleRetry(body, attempt, is429, kind) {
    const timer = setTimeout(() => {
      pendingRetries.delete(timer);
      doFetch(body, attempt, kind);
    }, retryDelay(attempt - 1, is429));
    pendingRetries.add(timer);
  }

  // node_modules/web-vitals/dist/web-vitals.js
  var e = -1;
  var t = (t2) => {
    addEventListener("pageshow", (n2) => {
      n2.persisted && (e = n2.timeStamp, t2(n2));
    }, true);
  };
  var n = (e2, t2, n2, i2) => {
    let s2, o2;
    return (r2) => {
      t2.value >= 0 && (r2 || i2) && (o2 = t2.value - (s2 ?? 0), (o2 || void 0 === s2) && (s2 = t2.value, t2.delta = o2, t2.rating = ((e3, t3) => e3 > t3[1] ? "poor" : e3 > t3[0] ? "needs-improvement" : "good")(t2.value, n2), e2(t2)));
    };
  };
  var i = (e2) => {
    requestAnimationFrame(() => requestAnimationFrame(e2));
  };
  var s = () => {
    const e2 = performance.getEntriesByType("navigation")[0];
    if (e2 && e2.responseStart > 0 && e2.responseStart < performance.now()) return e2;
  };
  var o = () => s()?.activationStart ?? 0;
  var r = (t2, n2 = -1) => {
    const i2 = s();
    let r2 = "navigate";
    e >= 0 ? r2 = "back-forward-cache" : i2 && (document.prerendering || o() > 0 ? r2 = "prerender" : document.wasDiscarded ? r2 = "restore" : i2.type && (r2 = i2.type.replace(/_/g, "-")));
    return { name: t2, value: n2, rating: "good", delta: 0, entries: [], id: `v5-${Date.now()}-${Math.floor(8999999999999 * Math.random()) + 1e12}`, navigationType: r2 };
  };
  var c = /* @__PURE__ */ new WeakMap();
  function a(e2, t2) {
    let n2 = c.get(t2);
    return n2 || (n2 = /* @__PURE__ */ new WeakMap(), c.set(t2, n2)), n2.get(e2) || n2.set(e2, new t2()), n2.get(e2);
  }
  var h = (e2, t2, n2 = {}) => {
    try {
      if (PerformanceObserver.supportedEntryTypes.includes(e2)) {
        const i2 = new PerformanceObserver((e3) => {
          queueMicrotask(() => {
            t2(e3.getEntries());
          });
        });
        return i2.observe({ type: e2, buffered: true, ...n2 }), i2;
      }
    } catch {
    }
  };
  var f = (e2) => {
    let t2 = false;
    return () => {
      t2 || (e2(), t2 = true);
    };
  };
  var l = -1;
  var u = /* @__PURE__ */ new Set();
  var m = () => "hidden" !== document.visibilityState || document.prerendering ? 1 / 0 : 0;
  var p = (e2) => {
    if ("hidden" === document.visibilityState) {
      if ("visibilitychange" === e2.type) for (const e3 of u) e3();
      isFinite(l) || (l = "visibilitychange" === e2.type ? e2.timeStamp : 0, removeEventListener("prerenderingchange", p, true));
    }
  };
  var g = () => {
    if (l < 0) {
      const e2 = o(), n2 = document.prerendering ? void 0 : globalThis.performance.getEntriesByType("visibility-state").find((t2) => "hidden" === t2.name && t2.startTime >= e2)?.startTime;
      l = n2 ?? m(), addEventListener("visibilitychange", p, true), addEventListener("prerenderingchange", p, true), t(() => {
        setTimeout(() => {
          l = m();
        });
      });
    }
    return { get firstHiddenTime() {
      return l;
    }, onHidden(e2) {
      u.add(e2);
    } };
  };
  var v = (e2) => {
    document.prerendering ? addEventListener("prerenderingchange", e2, true) : e2();
  };
  var y = [1800, 3e3];
  var T = (e2, s2 = {}) => {
    v(() => {
      const c2 = g();
      let a2, d = r("FCP");
      const f2 = h("paint", (e3) => {
        for (const t2 of e3) "first-contentful-paint" === t2.name && (f2.disconnect(), t2.startTime < c2.firstHiddenTime && (d.value = Math.max(t2.startTime - o(), 0), d.entries.push(t2), a2(true)));
      });
      f2 && (a2 = n(e2, d, y, s2.reportAllChanges), t((t2) => {
        d = r("FCP"), a2 = n(e2, d, y, s2.reportAllChanges), i(() => {
          d.value = performance.now() - t2.timeStamp, a2(true);
        });
      }));
    });
  };
  var P = 1 / 0;
  var A = (e2) => {
    const t2 = globalThis.requestIdleCallback || setTimeout, n2 = globalThis.cancelIdleCallback || clearTimeout;
    if ("hidden" === document.visibilityState) e2();
    else {
      const i2 = f(e2);
      let s2 = -1;
      const o2 = () => {
        n2(s2), i2();
      };
      addEventListener("visibilitychange", o2, { once: true, capture: true }), s2 = t2(() => {
        removeEventListener("visibilitychange", o2, { capture: true }), i2();
      });
    }
  };
  var q = class {
    constructor() {
      __publicField(this, "m");
    }
    h(e2) {
      this.m?.(e2);
    }
  };
  var N = [2500, 4e3];
  var x = (e2, s2 = {}) => {
    v(() => {
      const c2 = g();
      let d, l2 = r("LCP");
      const u2 = a(s2, q), m2 = (e3) => {
        s2.reportAllChanges || (e3 = e3.slice(-1));
        for (const t2 of e3) u2.h(t2), t2.startTime < c2.firstHiddenTime && (l2.value = Math.max(t2.startTime - o(), 0), l2.entries = [t2], d());
      }, p2 = h("largest-contentful-paint", m2);
      if (p2) {
        d = n(e2, l2, N, s2.reportAllChanges);
        const o2 = f(() => {
          m2(p2.takeRecords()), p2.disconnect(), d(true);
        }), c3 = (e3) => {
          e3.isTrusted && (A(o2), removeEventListener(e3.type, c3, { capture: true }));
        };
        for (const e3 of ["keydown", "click", "visibilitychange"]) addEventListener(e3, c3, { capture: true });
        t((t2) => {
          l2 = r("LCP"), d = n(e2, l2, N, s2.reportAllChanges), i(() => {
            l2.value = performance.now() - t2.timeStamp, d(true);
          });
        });
      }
    });
  };
  var H = [800, 1800];
  var O = (e2) => {
    document.prerendering ? v(() => O(e2)) : "complete" !== document.readyState ? addEventListener("load", () => O(e2), true) : setTimeout(e2);
  };
  var W = (e2, i2 = {}) => {
    let c2 = r("TTFB"), a2 = n(e2, c2, H, i2.reportAllChanges);
    O(() => {
      const d = s();
      d && (c2.value = Math.max(d.responseStart - o(), 0), c2.entries = [d], a2(true), t(() => {
        c2 = r("TTFB", 0), a2 = n(e2, c2, H, i2.reportAllChanges), a2(true);
      }));
    });
  };

  // src/vitals.ts
  var collectedVitals = [];
  var allowlist = [];
  var destroyed = false;
  var currentRouteTemplate = "";
  var routePageUrl = "";
  var loadRoute = null;
  var loadMetricsRegistered = false;
  function initVitals(queryParamsAllowlist3) {
    collectedVitals = [];
    destroyed = false;
    allowlist = queryParamsAllowlist3;
    currentRouteTemplate = "";
    loadRoute = null;
    pendingLoad = [];
    resetRouteVitals();
    if (!loadMetricsRegistered) {
      x(reportLoadMetric);
      T(reportLoadMetric);
      W(reportLoadMetric);
      loadMetricsRegistered = true;
    }
    observeLayoutShifts();
    observeInteractions();
  }
  var pendingLoad = [];
  function reportLoadMetric(metric) {
    if (destroyed) return;
    const entry = { name: metric.name, value: metric.value, timestamp: occurredAt(metric) };
    const idx = pendingLoad.findIndex((m2) => m2.name === entry.name);
    if (idx >= 0) pendingLoad[idx] = entry;
    else pendingLoad.push(entry);
  }
  function flushPendingLoad() {
    if (pendingLoad.length === 0) return;
    freezeLoadRoute();
    for (const m2 of pendingLoad) pushOrReplaceVital({ ...m2, page_url: loadRoute });
    pendingLoad = [];
  }
  function freezeLoadRoute() {
    if (loadRoute === null) loadRoute = routePageUrl;
  }
  function occurredAt(metric) {
    const entries = metric.entries ?? [];
    const last = entries[entries.length - 1];
    return toEpoch(last ? last.startTime : performance.now());
  }
  var clsObserver = null;
  var clsWindowOpen = false;
  var clsSessionValue = 0;
  var clsSessionMax = 0;
  var clsFirstShiftTs = 0;
  var clsLastShiftTs = 0;
  var clsEmittedValue = -1;
  function observeLayoutShifts() {
    if (!supportsEntry("layout-shift")) return;
    clsObserver = new PerformanceObserver((list) => processShiftEntries(list.getEntries()));
    clsObserver.observe({ type: "layout-shift", buffered: true });
  }
  function processShiftEntries(entries) {
    if (destroyed) return;
    for (const entry of entries) {
      if (entry.hadRecentInput) continue;
      if (clsWindowOpen && (entry.startTime - clsLastShiftTs > 1e3 || entry.startTime - clsFirstShiftTs > 5e3)) {
        clsSessionValue = entry.value;
        clsFirstShiftTs = entry.startTime;
      } else {
        if (!clsWindowOpen) {
          clsFirstShiftTs = entry.startTime;
          clsWindowOpen = true;
        }
        clsSessionValue += entry.value;
      }
      clsLastShiftTs = entry.startTime;
      if (clsSessionValue > clsSessionMax) clsSessionMax = clsSessionValue;
    }
  }
  var inpObserver = null;
  var firstInputObserver = null;
  var interactions = /* @__PURE__ */ new Map();
  var inpLastTs = 0;
  var inpEmittedValue = -1;
  function observeInteractions() {
    if (!supportsEntry("event")) return;
    inpObserver = new PerformanceObserver((list) => processEventEntries(list.getEntries()));
    inpObserver.observe({ type: "event", buffered: true, durationThreshold: 40 });
    if (supportsEntry("first-input")) {
      firstInputObserver = new PerformanceObserver((list) => processFirstInputEntries(list.getEntries()));
      firstInputObserver.observe({ type: "first-input", buffered: true });
    }
  }
  function processEventEntries(entries) {
    if (destroyed) return;
    for (const entry of entries) {
      const id = entry.interactionId ?? 0;
      if (id === 0) continue;
      recordInteraction(id, entry.duration, entry.startTime);
    }
  }
  function processFirstInputEntries(entries) {
    if (destroyed) return;
    for (const entry of entries) {
      const id = entry.interactionId ?? 0;
      recordInteraction(id !== 0 ? id : -1, entry.duration, entry.startTime);
    }
  }
  function drainObserverBuffers() {
    if (clsObserver) processShiftEntries(clsObserver.takeRecords());
    if (inpObserver) processEventEntries(inpObserver.takeRecords());
    if (firstInputObserver) processFirstInputEntries(firstInputObserver.takeRecords());
  }
  function recordInteraction(key, duration, startTime) {
    const prev = interactions.get(key) ?? 0;
    if (duration > prev) interactions.set(key, duration);
    if (startTime > inpLastTs) inpLastTs = startTime;
  }
  function computeRouteInp() {
    if (interactions.size === 0) return null;
    const sorted = [...interactions.values()].sort((a2, b) => b - a2);
    const idx = Math.min(sorted.length - 1, Math.floor(interactions.size / 50));
    return Math.round(sorted[idx]);
  }
  function finalizeRouteVitals() {
    if (destroyed) return;
    drainObserverBuffers();
    flushPendingLoad();
    if (clsSessionMax > 0 && clsSessionMax !== clsEmittedValue) {
      pushOrReplaceVital({
        name: "CLS",
        value: clsSessionMax,
        page_url: routePageUrl,
        timestamp: toEpoch(clsLastShiftTs)
      });
      clsEmittedValue = clsSessionMax;
    }
    const inp = computeRouteInp();
    if (inp !== null && inp !== inpEmittedValue) {
      pushOrReplaceVital({
        name: "INP",
        value: inp,
        page_url: routePageUrl,
        timestamp: toEpoch(inpLastTs)
      });
      inpEmittedValue = inp;
    }
  }
  function markVitalsNavigation() {
    freezeLoadRoute();
    resetRouteVitals();
  }
  function resetRouteVitals() {
    clsWindowOpen = false;
    clsSessionValue = 0;
    clsSessionMax = 0;
    clsFirstShiftTs = 0;
    clsLastShiftTs = 0;
    clsEmittedValue = -1;
    interactions = /* @__PURE__ */ new Map();
    inpLastTs = 0;
    inpEmittedValue = -1;
    try {
      routePageUrl = resolvePageUrl();
    } catch {
      routePageUrl = "";
    }
  }
  function normalizeRouteTemplate(template) {
    return stripTrailingSlash((template ?? "").trim());
  }
  function currentRoute() {
    return currentRouteTemplate || redactedPageRoute() || stripTrailingSlash(location.pathname);
  }
  function setRouteTemplate(template) {
    currentRouteTemplate = normalizeRouteTemplate(template);
    routePageUrl = resolvePageUrl();
  }
  function drainVitals() {
    const vitals = collectedVitals;
    collectedVitals = [];
    return vitals;
  }
  function destroyVitals() {
    destroyed = true;
    collectedVitals = [];
    currentRouteTemplate = "";
    loadRoute = null;
    pendingLoad = [];
    resetRouteVitals();
    attemptCleanup("cls observer", () => clsObserver?.disconnect());
    attemptCleanup("inp observer", () => inpObserver?.disconnect());
    attemptCleanup("first input observer", () => firstInputObserver?.disconnect());
    clsObserver = null;
    inpObserver = null;
    firstInputObserver = null;
  }
  function resolvePageUrl() {
    return currentRouteTemplate || redactedPageRoute() || scrubPageUrl(location.href, allowlist);
  }
  function toEpoch(entryTime) {
    return Math.round(timeOrigin() + entryTime);
  }
  function pushOrReplaceVital(entry) {
    const idx = collectedVitals.findIndex(
      (v2) => v2.name === entry.name && v2.page_url === entry.page_url
    );
    if (idx >= 0) collectedVitals[idx] = entry;
    else collectedVitals.push(entry);
  }
  function supportsEntry(type) {
    return typeof PerformanceObserver !== "undefined" && Array.isArray(PerformanceObserver.supportedEntryTypes) && PerformanceObserver.supportedEntryTypes.includes(type);
  }

  // src/errors.ts
  var errorListeners = [];
  var config;
  var appVersion;
  var serviceName;
  var beforeErrorHook;
  var allowlist2 = [];
  var pageUrlAtInit = "";
  var networkBlocklist = [];
  var reportedRequestErrors = /* @__PURE__ */ new WeakSet();
  var suppressedRequestErrors = /* @__PURE__ */ new WeakMap();
  function trackable(error) {
    return error !== null && (typeof error === "object" || typeof error === "function");
  }
  function alreadyReported(error) {
    return trackable(error) && reportedRequestErrors.has(error);
  }
  function handledRecently(error) {
    if (alreadyReported(error)) return true;
    if (!trackable(error)) return false;
    const until = suppressedRequestErrors.get(error);
    return until !== void 0 && Date.now() < until;
  }
  var lastErrorTimestamp = 0;
  function getLastErrorTimestamp() {
    return lastErrorTimestamp;
  }
  var dedupeWindow = [];
  var DEDUPE_MAX_COUNT = 5;
  var DEDUPE_WINDOW_MS = 1e4;
  var RATE_LIMIT_MAX = 100;
  var RATE_LIMIT_WINDOW_MS = 1e4;
  var rateWindowStart = 0;
  var rateWindowCount = 0;
  var SUPPRESSION_HOLD_MS = Math.max(RATE_LIMIT_WINDOW_MS, DEDUPE_WINDOW_MS);
  var MAX_CONTEXT_BYTES = BEACON_MAX_BYTES / 2;
  var hasLoggedHookFailure = false;
  var CONTEXT_TOO_LARGE = `[Truncated: over ${MAX_CONTEXT_BYTES / 1024} KB]`;
  function withoutContext(incoming, error) {
    if (!hasLoggedHookFailure) {
      hasLoggedHookFailure = true;
      logError("beforeError threw; errors go out without their context", error);
    }
    return { ...incoming, context: void 0 };
  }
  function rateLimited(now) {
    if (now - rateWindowStart >= RATE_LIMIT_WINDOW_MS) {
      rateWindowStart = now;
      rateWindowCount = 0;
    }
    rateWindowCount++;
    return rateWindowCount > RATE_LIMIT_MAX;
  }
  var errorHandler = null;
  var rejectionHandler = null;
  function initErrors(resolved2, queryParamsAllowlist3, version, beforeError, service = DEFAULT_SERVICE_NAME, blockedRequests = []) {
    destroyErrors();
    config = resolved2;
    allowlist2 = queryParamsAllowlist3;
    pageUrlAtInit = location.href;
    appVersion = version;
    serviceName = service;
    networkBlocklist = blockedRequests;
    beforeErrorHook = beforeError;
    errorHandler = (event) => {
      if (handledRecently(event.error)) return;
      handleError(
        event.message,
        event.filename,
        event.lineno,
        event.colno,
        stackOf(event.error, event.error?.stack),
        void 0,
        event.error?.name
      );
    };
    window.addEventListener("error", errorHandler);
    rejectionHandler = (event) => {
      const reason = event.reason;
      if (handledRecently(reason)) return;
      const asError = errorLike(reason);
      const message = asError ? asError.message : stringifyReason(reason);
      handleError(
        message,
        void 0,
        void 0,
        void 0,
        stackOf(reason, asError?.stack),
        void 0,
        asError?.name
      );
    };
    window.addEventListener("unhandledrejection", rejectionHandler);
  }
  function destroyErrors() {
    if (errorHandler) {
      const handler = errorHandler;
      errorHandler = null;
      attemptCleanup("error listener", () => window.removeEventListener("error", handler));
    }
    if (rejectionHandler) {
      const handler = rejectionHandler;
      rejectionHandler = null;
      attemptCleanup("rejection listener", () => window.removeEventListener("unhandledrejection", handler));
    }
    dedupeWindow = [];
    rateWindowStart = 0;
    rateWindowCount = 0;
    lastErrorTimestamp = 0;
    errorListeners.length = 0;
    reportedRequestErrors = /* @__PURE__ */ new WeakSet();
    suppressedRequestErrors = /* @__PURE__ */ new WeakMap();
    hasLoggedHookFailure = false;
  }
  function reportError(error, context) {
    if (alreadyReported(error)) return;
    if (isOwnLogLine()) return;
    handleError(
      error.message,
      void 0,
      void 0,
      void 0,
      stackOf(error, error.stack),
      context,
      error.name
    );
  }
  function reportRequestError(result) {
    if (!result.trace || result.aborted) return;
    const serverError = result.status !== void 0 && result.status >= 500 && result.status <= 599;
    if (!serverError && !result.timedOut) return;
    if (result.timedOut && navigator.onLine === false) return;
    const parsed = safeUrl(result.url);
    if (!parsed || networkBlocklist.some((pattern) => globMatch(pattern, parsed.host + parsed.pathname))) return;
    const url = scrubUrl(result.url, allowlist2);
    const errorClass = serverError ? "HTTPError" : "TimeoutError";
    const failure = serverError ? `HTTP ${result.status}` : "timed out";
    const durationMs = Math.max(0, result.endTime - result.startTime);
    const outcome = handleError(
      `${result.method} ${url}: ${failure}`,
      void 0,
      void 0,
      void 0,
      void 0,
      // The same duration rides the params, where `beforeError` can redact it.
      // The span is built from the field below, which the hook cannot reach.
      { request: {
        url,
        method: result.method,
        ...result.status === void 0 ? {} : { status: result.status },
        duration_ms: durationMs
      } },
      errorClass,
      {
        trace_id: result.trace.traceId,
        span_id: result.trace.spanId,
        start_time_ms: result.startTime,
        duration_ms: durationMs
      },
      result.endTime
    );
    const reason = result.failureReason;
    if (!trackable(reason)) return;
    if (outcome === "sent") {
      reportedRequestErrors.add(reason);
    } else if (outcome === "suppressed") {
      suppressedRequestErrors.set(reason, Date.now() + SUPPRESSION_HOLD_MS);
    }
  }
  function handleError(message, filename, lineno, colno, stack, context, errorClass, trace, occurredAt2) {
    if (!config.enabled) return "dropped";
    if (isOwnError(filename, stack)) return "dropped";
    if (message === "Script error." && !stack) return "dropped";
    if (config.sampleRate < 1 && Math.random() >= config.sampleRate) return "suppressed";
    if (rateLimited(Date.now())) return "suppressed";
    const incoming = {
      message,
      error_class: errorClass,
      filename,
      lineno,
      colno,
      stack,
      context
    };
    const hookResult = applyHook(beforeErrorHook, incoming, withoutContext);
    if (hookResult && typeof hookResult.then === "function") {
      logError(
        "beforeError returned a Promise. Async beforeError is not supported; the error was dropped. Move async work outside the hook (e.g. perform it before calling captureError)."
      );
      return "dropped";
    }
    if (!hookResult) return "dropped";
    const effective = hookResult;
    const now = Date.now();
    lastErrorTimestamp = now;
    addBreadcrumb({
      timestamp: occurredAt2 ?? now,
      category: "error",
      message: effective.message.slice(0, 200)
    });
    const dedupeKey = dedupeKeyFor(effective.message, effective.stack);
    if (checkDedupe(dedupeKey, now)) return "suppressed";
    const payload = {
      type: "error",
      timestamp: occurredAt2 ?? now,
      // Already filtered (UX-only categories excluded) and capped to 25 by
      // the error-context ring buffer in breadcrumbs.ts.
      breadcrumbs: getErrorBreadcrumbs(),
      app_version: appVersion,
      ...effective
    };
    if (payload.context) {
      const context2 = pruneRecordForJson(payload.context);
      payload.context = byteSize(JSON.stringify(context2)) > MAX_CONTEXT_BYTES ? { value: CONTEXT_TOO_LARGE } : context2;
    }
    sendError(toFrontendTransaction(payload, trace));
    if (errorListeners.length > 0) {
      payload.session = getSessionContext();
      for (const l2 of errorListeners) {
        try {
          l2(payload);
        } catch {
        }
      }
    }
    return "sent";
  }
  function toFrontendTransaction(error, trace) {
    return {
      // Only an observed request failure carries the request's identity.
      // Ordinary JavaScript errors receive independent IDs during ingestion.
      ...trace,
      // Server expects unix seconds, not milliseconds.
      timestamp: Math.floor(error.timestamp / 1e3),
      namespace: "browser",
      // The action groups the errors. A template such as "/users/:id" prevents
      // one error group for each ID in the URL.
      action: currentRoute(),
      revision: error.app_version,
      service_name: serviceName,
      ...error.context && Object.keys(error.context).length > 0 ? { params: error.context } : {},
      error: {
        name: error.error_class || "Error",
        message: error.message,
        backtrace: error.stack ? scrubStack(error.stack).split("\n") : []
      },
      breadcrumbs: error.breadcrumbs.map(toTransactionBreadcrumb),
      // Error tags are exactly what the host set via setTags (already coerced and
      // capped). The SDK injects no identity of its own — user identity rides the
      // session stream, not error tags; a host that wants user on errors sets it
      // explicitly via setTags.
      tags: getTags(),
      // The full href can contain a token or an OAuth fragment.
      environment: {
        url: scrubPageUrl(location.href, allowlist2),
        ...navigator.onLine === false ? { offline: "true" } : {}
      },
      user_agent: navigator.userAgent
    };
  }
  function toTransactionBreadcrumb(b) {
    const data = b.data ?? {};
    return {
      timestamp: Math.floor(b.timestamp / 1e3),
      category: b.category,
      action: actionForBreadcrumb(b.category, data),
      message: b.message,
      metadata: data
    };
  }
  function actionForBreadcrumb(category, data) {
    switch (category) {
      case "navigation":
        return String(data.to ?? data.url ?? "");
      case "click":
      case "rage_click":
      case "dead_click":
      case "error_click":
        return String(data.selector ?? "");
      case "network":
        return String(data.url ?? "");
      case "console":
        return String(data.level ?? "");
      case "visibility":
      case "connectivity":
      case "tab":
        return String(data.state ?? "");
      default:
        return String(data.action ?? "");
    }
  }
  var SDK_MARKERS = ["@appsignal/browser", "browser.umd.js", "browser.esm.js"];
  function escapeRegExp(text) {
    return text.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
  }
  function withoutFragment(url) {
    const hashStart = url.indexOf("#");
    return hashStart === -1 ? url : url.slice(0, hashStart);
  }
  function scrubStack(stack) {
    const urls = [pageUrlAtInit, location.href].flatMap((url) => [url, withoutFragment(url)]);
    let scrubbed = stack;
    for (const url of new Set(urls)) {
      const safe = url ? scrubUrl(url, allowlist2) : url;
      if (safe !== url) {
        scrubbed = scrubbed.replace(new RegExp(`${escapeRegExp(url)}(?=:\\d)`, "g"), () => safe);
      }
    }
    return scrubbed;
  }
  function stackOf(error, stack) {
    if (!stack || !isRequestFailure(error)) return stack;
    return stack.split("\n").filter((line) => !SDK_MARKERS.some((marker) => line.includes(marker))).join("\n");
  }
  function isOwnError(filename, stack) {
    const haystack = (filename || "") + (stack || "");
    return SDK_MARKERS.some((marker) => haystack.includes(marker));
  }
  function stringifyReason(reason) {
    if (reason === null || typeof reason !== "object") return String(reason);
    let json;
    try {
      json = JSON.stringify(reason);
      if (json && json !== "{}") return json;
    } catch {
    }
    try {
      const text = String(reason);
      if (!text.startsWith("[object ")) return text;
    } catch {
    }
    const className = reason.constructor?.name;
    return className && className !== "Object" ? className : json ?? "[object Object]";
  }
  function dedupeKeyFor(message, stack) {
    const frames = stack?.split("\n").slice(1, 4).map((f2) => f2.trim()).join("|") || "";
    return `${message}|${frames}`;
  }
  function checkDedupe(key, now) {
    while (dedupeWindow.length > 0 && now - dedupeWindow[0].firstSeen > DEDUPE_WINDOW_MS) {
      dedupeWindow.shift();
    }
    const existing = dedupeWindow.find((e2) => e2.key === key);
    if (existing) {
      existing.count++;
      return existing.count > DEDUPE_MAX_COUNT;
    }
    dedupeWindow.push({ key, count: 1, firstSeen: now });
    return false;
  }

  // src/tracing.ts
  var TRACESTATE_UNSAFE_CHARACTERS = /[^\x20-\x7E]|[,=;]/g;
  var TRACESTATE_MAX_VALUE_LENGTH = 256;
  var targets = [];
  var unregisters = [];
  function initTracing(tracePropagationTargets, serviceName2 = DEFAULT_SERVICE_NAME) {
    destroyTracing();
    targets = tracePropagationTargets;
    if (targets.length === 0) return;
    const service = tracestateField(serviceName2);
    unregisters.push(onBeforeRequest((ctx) => {
      if (!shouldPropagate(ctx.url)) return;
      const caller = parseTraceparent(ctx.headers.get("traceparent"));
      if (caller) {
        ctx.trace = caller;
        return;
      }
      const traceId = randomHex(16);
      const spanId = randomHex(8);
      ctx.headers.set("traceparent", `00-${traceId}-${spanId}-01`);
      ctx.trace = { traceId, spanId };
      ctx.headers.set("tracestate", `appsignal=${tracestateValue(service)}`);
    }));
  }
  function tracestateValue(service) {
    const value = `service:${service};action:${tracestateField(currentRoute())}`;
    return value.slice(0, TRACESTATE_MAX_VALUE_LENGTH).trimEnd();
  }
  function tracestateField(text) {
    return text.replace(TRACESTATE_UNSAFE_CHARACTERS, "_");
  }
  function parseTraceparent(value) {
    if (!value) return void 0;
    const parts = value.trim().match(/^([0-9a-f]{2})-([0-9a-f]{32})-([0-9a-f]{16})-([0-9a-f]{2})(-.*)?$/);
    if (!parts) return void 0;
    const [, version, traceId, spanId, , extension] = parts;
    if (version === "ff" || version === "00" && extension !== void 0) return void 0;
    if (/^0+$/.test(traceId) || /^0+$/.test(spanId)) return void 0;
    return { traceId, spanId };
  }
  function traceIdForRequest(result) {
    return result.trace?.traceId;
  }
  function destroyTracing() {
    for (const unregister of unregisters) unregister();
    unregisters = [];
    targets = [];
  }
  function shouldPropagate(url) {
    const parsed = safeUrl(url);
    if (!parsed) return false;
    return targets.some((pattern) => matchesUrl(pattern, parsed));
  }
  function randomHex(numBytes) {
    return toHex(randomBytes(numBytes));
  }

  // src/breadcrumbs.ts
  var SESSION_BUFFER_CAPACITY = 100;
  var ERROR_BUFFER_CAPACITY = 25;
  var HOOK_FAILED_MESSAGE = "[Removed: beforeBreadcrumb failed]";
  var ERROR_BUFFER_CATEGORIES = /* @__PURE__ */ new Set([
    "navigation",
    "click",
    "network",
    "console",
    "error",
    "long_task",
    "visibility",
    "connectivity"
  ]);
  var sessionBuffer = new RingBuffer(SESSION_BUFFER_CAPACITY);
  var errorBuffer = new RingBuffer(ERROR_BUFFER_CAPACITY);
  var config2;
  var beforeBreadcrumbHook;
  var hasLoggedHookFailure2 = false;
  var queryParamsAllowlist2 = [];
  var networkBlocklist2 = [];
  var maskTextSelector = null;
  var blockElementSelector = null;
  var internalEndpoints = [];
  function setPrivacyDom(dom) {
    maskTextSelector = dom.maskText.length ? dom.maskText.join(", ") : null;
    blockElementSelector = dom.blockElement.length ? dom.blockElement.join(", ") : null;
  }
  var origConsoleWarn;
  var origConsoleError;
  var cleanups = [];
  var NAV_METHODS = ["pushState", "replaceState"];
  var preNavListeners = [];
  var postNavListeners = [];
  var navigationHookInstalled = false;
  var popstateHandler = null;
  var navGeneration = 0;
  function onBeforeNavigation(fn) {
    preNavListeners.push(fn);
    ensureNavigationHook();
  }
  function onAfterNavigation(fn) {
    postNavListeners.push(fn);
    ensureNavigationHook();
  }
  function ensureNavigationHook() {
    if (navigationHookInstalled) return;
    navigationHookInstalled = true;
    const generation = ++navGeneration;
    const dispatchPre = () => {
      if (generation !== navGeneration) return;
      for (const fn of preNavListeners) fn();
    };
    const dispatchPost = () => {
      if (generation !== navGeneration) return;
      for (const fn of postNavListeners) fn();
    };
    for (const method of NAV_METHODS) {
      const current = history[method];
      const previous = current.__appsignalOrig ?? current;
      const wrapper = function(...args) {
        dispatchPre();
        previous.apply(this, args);
        dispatchPost();
      };
      wrapper.__appsignalOrig = previous;
      history[method] = wrapper;
    }
    if (popstateHandler) window.removeEventListener("popstate", popstateHandler);
    popstateHandler = () => {
      dispatchPre();
      dispatchPost();
    };
    window.addEventListener("popstate", popstateHandler);
  }
  function initBreadcrumbs(resolved2, internalEndpointsForFilter, privacyQueryParamsAllowlist = [], privacyNetworkBlocklist = [], privacyDom = { maskText: [], blockElement: [] }, beforeBreadcrumb) {
    destroyBreadcrumbs();
    config2 = resolved2;
    beforeBreadcrumbHook = beforeBreadcrumb;
    queryParamsAllowlist2 = privacyQueryParamsAllowlist;
    networkBlocklist2 = privacyNetworkBlocklist;
    setPrivacyDom(privacyDom);
    internalEndpoints = internalEndpointsForFilter;
    sessionBuffer = new RingBuffer(SESSION_BUFFER_CAPACITY);
    errorBuffer = new RingBuffer(ERROR_BUFFER_CAPACITY);
    initClicks();
    initNavigation();
    onAfterNavigation(() => {
      lastEffectTime = Date.now();
    });
    if (document.readyState === "complete") {
      recordDocumentLoad();
    } else {
      window.addEventListener("load", () => recordDocumentLoad(), { once: true });
    }
    initResourceTimingObserver();
    cleanups.push(
      onAfterRequest((result) => {
        if (!config2.network) return;
        if (isCollectEndpoint(result.url) || isBlocklisted(result.url)) return;
        recordNetworkBreadcrumb(result);
      })
    );
    initConsole();
    initLongTasks();
    initScrollDepth();
    initVisibility();
    initConnectivity();
    initTabLifecycle();
  }
  function withoutText(breadcrumb, error) {
    if (!hasLoggedHookFailure2) {
      hasLoggedHookFailure2 = true;
      logError("beforeBreadcrumb threw; breadcrumbs go out without their message and data", error);
    }
    return { timestamp: breadcrumb.timestamp, category: breadcrumb.category, message: HOOK_FAILED_MESSAGE };
  }
  function addBreadcrumb(breadcrumb) {
    const result = applyHook(beforeBreadcrumbHook, breadcrumb, withoutText);
    if (!result) return null;
    if (beforeBreadcrumbHook) pruneData(result);
    sessionBuffer.push(result);
    if (ERROR_BUFFER_CATEGORIES.has(result.category)) {
      errorBuffer.push(result);
    }
    return result;
  }
  function pruneData(breadcrumb) {
    if (breadcrumb.data) {
      breadcrumb.data = pruneRecordForJson(breadcrumb.data);
    }
  }
  function addManualBreadcrumb(input) {
    const result = applyHook(beforeBreadcrumbHook, {
      timestamp: Date.now(),
      category: input.category,
      message: input.message,
      data: input.data
    }, withoutText);
    if (!result) return;
    pruneData(result);
    sessionBuffer.push(result);
    errorBuffer.push(result);
  }
  function getErrorBreadcrumbs() {
    return errorBuffer.snapshot();
  }
  function drainBreadcrumbs() {
    return sessionBuffer.drain();
  }
  var RAGE_CLICK_THRESHOLD = 3;
  var RAGE_CLICK_WINDOW_MS = 1e3;
  var RAGE_CLICK_MAX_DISTANCE_PX = 100;
  var recentClicks = [];
  function clickDistance(a2, b) {
    const dx = a2.x - b.x;
    const dy = a2.y - b.y;
    return Math.sqrt(dx * dx + dy * dy);
  }
  function initClicks() {
    const handler = (e2) => {
      if (!config2.clicks) return;
      const target = e2.target;
      if (blockElementSelector && target.closest(blockElementSelector)) return;
      const now = Date.now();
      const selector = elementSelector(target);
      const x2 = Math.round(e2.clientX);
      const y2 = Math.round(e2.clientY);
      addBreadcrumb({
        timestamp: now,
        category: "click",
        message: selector,
        data: { x: x2, y: y2 }
      });
      const click = { x: x2, y: y2, time: now };
      recentClicks.push(click);
      recentClicks = recentClicks.filter((c2) => now - c2.time < RAGE_CLICK_WINDOW_MS);
      const nearby = recentClicks.filter((c2) => clickDistance(c2, click) <= RAGE_CLICK_MAX_DISTANCE_PX);
      if (nearby.length >= RAGE_CLICK_THRESHOLD) {
        addBreadcrumb({
          timestamp: now,
          category: "rage_click",
          message: selector,
          data: { x: x2, y: y2 }
        });
        recentClicks = [];
      }
      if (isInteractable(e2.target)) {
        scheduleClickDetection({
          selector,
          clickTime: now,
          category: "dead_click",
          windowMs: 300,
          x: x2,
          y: y2
        });
      }
      detectErrorClick(selector, now, x2, y2);
    };
    document.addEventListener("click", handler, { capture: true, passive: true });
    cleanups.push(() => document.removeEventListener("click", handler, { capture: true }));
  }
  var INTERACTABLE_TAGS = /* @__PURE__ */ new Set([
    "A",
    "BUTTON",
    "INPUT",
    "SELECT",
    "TEXTAREA",
    "SUMMARY",
    "OPTION"
  ]);
  function isInteractable(el) {
    let node = el;
    while (node) {
      if (INTERACTABLE_TAGS.has(node.tagName)) return true;
      if (node.getAttribute("role") === "button" || node.getAttribute("role") === "link") return true;
      if (node.hasAttribute("onclick") || node.hasAttribute("tabindex")) return true;
      if (node.tagName === "LABEL" && node.hasAttribute("for")) return true;
      node = node.parentElement;
    }
    return false;
  }
  var lastEffectTime = 0;
  var effectObserverActive = false;
  var effectMutationObserver = null;
  var pendingDetections = 0;
  function startEffectObservers() {
    if (effectObserverActive) return;
    effectObserverActive = true;
    effectMutationObserver = new MutationObserver(() => {
      lastEffectTime = Date.now();
    });
    effectMutationObserver.observe(document.body, { childList: true, subtree: true });
  }
  function stopEffectObservers() {
    if (!effectObserverActive) return;
    effectObserverActive = false;
    if (effectMutationObserver) {
      effectMutationObserver.disconnect();
      effectMutationObserver = null;
    }
  }
  function scheduleClickDetection({
    selector,
    clickTime,
    category,
    windowMs,
    x: x2,
    y: y2
  }) {
    const detectionStartTime = Date.now();
    pendingDetections++;
    startEffectObservers();
    setTimeout(() => {
      const hadEffect = lastEffectTime > detectionStartTime;
      pendingDetections--;
      if (pendingDetections === 0) {
        stopEffectObservers();
      }
      if (!hadEffect) {
        addBreadcrumb({
          timestamp: clickTime,
          category,
          message: selector,
          data: { x: x2, y: y2 }
        });
      }
    }, windowMs);
  }
  function detectErrorClick(selector, clickTime, x2, y2) {
    const errorBefore = getLastErrorTimestamp();
    setTimeout(() => {
      const errorAfter = getLastErrorTimestamp();
      if (errorAfter > errorBefore && errorAfter - clickTime < 1e3) {
        addBreadcrumb({
          timestamp: clickTime,
          category: "error_click",
          message: selector,
          data: { x: x2, y: y2 }
        });
      }
    }, 1e3);
  }
  function elementSelector(el) {
    if (!el) return "unknown";
    const breadcrumbLabel = findAttribute(el, "data-breadcrumb");
    if (breadcrumbLabel) return breadcrumbLabel;
    const text = findMeaningfulText(el);
    const semantic = detectSemantic(el);
    if (semantic && text) return `${semantic} "${text}"`;
    if (semantic) return semantic;
    if (text) return `${basicSelector(el)} "${text}"`;
    return basicSelector(el);
  }
  function basicSelector(el) {
    let s2 = el.tagName.toLowerCase();
    if (el.id) s2 += `#${el.id}`;
    return s2;
  }
  function findMeaningfulText(el) {
    if (maskTextSelector && el.closest(maskTextSelector)) return "[masked]";
    const directText = getDirectText(el);
    if (directText) return directText;
    let current = el.parentElement;
    for (let i2 = 0; i2 < 5 && current; i2++) {
      if (current.tagName === "BODY" || current.tagName === "MAIN" || current.tagName === "SECTION") break;
      const ariaLabel = current.getAttribute("aria-label");
      if (ariaLabel) return ariaLabel.trim().slice(0, 50);
      const tag = current.tagName.toLowerCase();
      if (tag === "a" || tag === "button" || current.getAttribute("role") === "button") {
        const text = getDirectText(current);
        if (text) return text;
      }
      current = current.parentElement;
    }
    return "";
  }
  function getDirectText(el) {
    const text = (el.textContent || "").trim();
    if (text.length > 0) return text.slice(0, 50);
    const title = el.getAttribute("title");
    if (title) return title.trim().slice(0, 50);
    const ariaLabel = el.getAttribute("aria-label");
    if (ariaLabel) return ariaLabel.trim().slice(0, 50);
    const alt = el.alt;
    if (alt) return alt.trim().slice(0, 50);
    const placeholder = el.placeholder;
    if (placeholder) return placeholder.trim().slice(0, 50);
    return "";
  }
  function detectSemantic(el) {
    const tag = el.tagName.toLowerCase();
    const role = el.getAttribute("role");
    const type = el.type;
    if (role === "button") return "button";
    if (role === "link") return "link";
    if (role === "tab") return "tab";
    if (role === "menuitem") return "menu item";
    if (role === "checkbox") return "checkbox";
    if (role === "radio") return "radio";
    if (role === "switch") return "switch";
    if (role === "option") return "option";
    if (role === "navigation") return "navigation";
    if (tag === "a") return "link";
    if (tag === "button") return "button";
    if (tag === "input" && type === "submit") return "submit button";
    if (tag === "input" && type === "checkbox") return "checkbox";
    if (tag === "input" && type === "radio") return "radio";
    if (tag === "input") return "input";
    if (tag === "select") return "dropdown";
    if (tag === "textarea") return "text area";
    if (tag === "details" || tag === "summary") return "expandable";
    if (tag === "nav") return "navigation";
    if (tag === "th") return "table header";
    if (tag === "td") return "table cell";
    if (tag === "li") return "list item";
    if (tag === "label") return "label";
    if (tag === "img") return "image";
    if (tag === "video") return "video";
    if (tag === "svg" || tag === "path" || tag === "circle" || tag === "rect" || tag === "g") {
      return "icon";
    }
    return "";
  }
  function findAttribute(el, attr) {
    let current = el;
    for (let i2 = 0; i2 < 5 && current; i2++) {
      const val = current.getAttribute(attr);
      if (val) return val;
      current = current.parentElement;
    }
    return "";
  }
  function recordDocumentLoad() {
    if (!config2.network) return;
    try {
      const entries = performance.getEntriesByType("navigation");
      if (entries.length === 0) return;
      const nav = entries[0];
      if (isBlocklisted(nav.name)) return;
      const url = scrubUrl(nav.name, queryParamsAllowlist2);
      const duration = Math.round(nav.responseEnd - nav.startTime);
      const data = {
        initiator: "document",
        method: "GET",
        url,
        status: nav.responseStatus || 200,
        duration
      };
      const rt = timingPhases(nav);
      if (Object.keys(rt).length > 0) data.resource_timing = rt;
      addBreadcrumb({
        timestamp: Math.round(nav.startTime + timeOrigin()),
        category: "network",
        message: `GET ${url}`,
        data
      });
    } catch {
    }
  }
  function initNavigation() {
    let lastUrl = location.href;
    const scrubbedInitial = scrubUrl(lastUrl, queryParamsAllowlist2);
    addBreadcrumb({
      timestamp: Date.now(),
      category: "navigation",
      message: scrubbedInitial,
      data: { to: scrubbedInitial }
    });
    const recordNav = () => {
      const newUrl = location.href;
      if (newUrl !== lastUrl) {
        const from = scrubUrl(lastUrl, queryParamsAllowlist2);
        const to = scrubUrl(newUrl, queryParamsAllowlist2);
        addBreadcrumb({
          timestamp: Date.now(),
          category: "navigation",
          message: `${from} \u2192 ${to}`,
          data: { from, to }
        });
        lastUrl = newUrl;
        touchActivity();
      }
    };
    onAfterNavigation(recordNav);
    window.addEventListener("hashchange", recordNav);
    cleanups.push(() => window.removeEventListener("hashchange", recordNav));
  }
  var resourceTimings = [];
  var TIMING_MAX_AGE_MS = 3e4;
  var TIMING_MAX_ENTRIES = 200;
  var resourceObserverInstalled = false;
  var pendingTimingEnrichments = [];
  function awaitResourceTiming(result, data) {
    pendingTimingEnrichments.push({
      url: result.url,
      startTime: result.startTime,
      endTime: result.endTime,
      data,
      addedAt: Date.now()
    });
    if (pendingTimingEnrichments.length > TIMING_MAX_ENTRIES) {
      pendingTimingEnrichments = pendingTimingEnrichments.slice(-TIMING_MAX_ENTRIES);
    }
  }
  function drainTimingEnrichments(now) {
    if (pendingTimingEnrichments.length === 0) return;
    const stillPending = [];
    for (const pending of pendingTimingEnrichments) {
      if (now - pending.addedAt > TIMING_MAX_AGE_MS) continue;
      const found = getResourceTiming(pending.url, pending.startTime, pending.endTime);
      if (found.timing) {
        pending.data.resource_timing = found.timing;
      } else if (!found.consumed) {
        stillPending.push(pending);
      }
    }
    pendingTimingEnrichments = stillPending;
  }
  function initResourceTimingObserver() {
    if (typeof PerformanceObserver === "undefined") return;
    try {
      const observer = new PerformanceObserver((list) => {
        const now = Date.now();
        for (const entry of list.getEntries()) {
          const rt = entry;
          if (rt.initiatorType === "xmlhttprequest" || rt.initiatorType === "fetch") {
            lastEffectTime = now;
            resourceTimings.push({ entry: rt, addedAt: now });
          }
        }
        resourceTimings = resourceTimings.filter((t2) => now - t2.addedAt <= TIMING_MAX_AGE_MS).slice(-TIMING_MAX_ENTRIES);
        drainTimingEnrichments(now);
      });
      observer.observe({ type: "resource", buffered: true });
      resourceObserverInstalled = true;
      cleanups.push(() => observer.disconnect());
    } catch {
    }
  }
  function getResourceTiming(url, requestStart, requestEnd) {
    if (resourceTimings.length === 0) return { consumed: false };
    const origin = timeOrigin();
    let resolved2;
    let best;
    let bestDistance = Infinity;
    for (const candidate of resourceTimings) {
      const { entry } = candidate;
      if (entry.name !== url) {
        resolved2 ?? (resolved2 = new URL(url, location.origin).href);
        if (entry.name !== resolved2) continue;
      }
      const entryStart = origin + entry.startTime;
      if (origin + entry.responseEnd < requestStart - 1e3) continue;
      if (entryStart > requestEnd + 1e3) continue;
      const distance = Math.abs(entryStart - requestStart);
      if (distance < bestDistance) {
        bestDistance = distance;
        best = candidate;
      }
    }
    if (!best) return { consumed: false };
    resourceTimings.splice(resourceTimings.indexOf(best), 1);
    if (best.entry.responseStart === 0) return { consumed: true };
    const timing = timingPhases(best.entry);
    return Object.keys(timing).length > 0 ? { consumed: true, timing } : { consumed: true };
  }
  function timingPhases(entry) {
    const timing = {};
    const dns = entry.domainLookupEnd - entry.domainLookupStart;
    const connect = entry.connectEnd - entry.connectStart;
    const ssl = entry.secureConnectionStart > 0 ? entry.connectEnd - entry.secureConnectionStart : 0;
    const ttfb = entry.responseStart - entry.requestStart;
    const download = entry.responseEnd - entry.responseStart;
    if (dns > 0) timing.dns = Math.round(dns);
    if (connect > 0) timing.connect = Math.round(connect);
    if (ssl > 0) timing.ssl = Math.round(ssl);
    if (ttfb > 0) timing.ttfb = Math.round(ttfb);
    if (download > 0) timing.download = Math.round(download);
    if (entry.transferSize > 0) timing.transfer_size = entry.transferSize;
    if (entry.encodedBodySize > 0) timing.encoded_body_size = entry.encodedBodySize;
    if (entry.decodedBodySize > 0) timing.decoded_body_size = entry.decodedBodySize;
    if (entry.nextHopProtocol) timing.protocol = entry.nextHopProtocol;
    return timing;
  }
  function isBlocklisted(url) {
    const parsed = safeUrl(url);
    if (!parsed) return false;
    return networkBlocklist2.some((pattern) => globMatch(pattern, parsed.host + parsed.pathname));
  }
  function isCollectEndpoint(url) {
    return internalEndpoints.some((e2) => url.includes(e2));
  }
  function recordNetworkBreadcrumb(result) {
    const initiator = result.xhr ? "xhr" : "fetch";
    const filteredUrl = scrubUrl(result.url, queryParamsAllowlist2);
    const traceId = traceIdForRequest(result);
    if (result.aborted) return;
    if (result.error) {
      const data2 = {
        initiator,
        method: result.method,
        url: filteredUrl,
        error: true
      };
      if (traceId) data2.trace_id = traceId;
      addBreadcrumb({
        timestamp: result.startTime,
        category: "network",
        message: `${result.method} ${filteredUrl} (error)`,
        data: data2
      });
      return;
    }
    const data = {
      initiator,
      method: result.method,
      url: filteredUrl,
      status: result.status,
      duration: result.endTime - result.startTime
    };
    if (traceId) data.trace_id = traceId;
    const found = getResourceTiming(result.url, result.startTime, result.endTime);
    if (found.timing) data.resource_timing = found.timing;
    const stored = addBreadcrumb({
      timestamp: result.startTime,
      category: "network",
      message: `${result.method} ${filteredUrl} ${result.status}`,
      data
    });
    if (!found.consumed && resourceObserverInstalled && stored?.data) {
      awaitResourceTiming(result, stored.data);
    }
    touchActivity();
  }
  function initConsole() {
    origConsoleWarn = console.warn.bind(console);
    origConsoleError = console.error.bind(console);
    console.warn = function(...args) {
      if (config2.console && !isOwnLogLine()) {
        try {
          addBreadcrumb({
            timestamp: Date.now(),
            category: "console",
            message: formatConsoleArgs(args).slice(0, 200),
            data: { level: "warn" }
          });
        } catch {
        }
      }
      origConsoleWarn(...args);
    };
    console.error = function(...args) {
      if (config2.console && !isOwnLogLine()) {
        try {
          addBreadcrumb({
            timestamp: Date.now(),
            category: "console",
            message: formatConsoleArgs(args).slice(0, 200),
            data: { level: "error" }
          });
        } catch {
        }
      }
      origConsoleError(...args);
    };
    cleanups.push(() => {
      console.warn = origConsoleWarn;
      console.error = origConsoleError;
    });
  }
  function formatConsoleArgs(args) {
    return args.map(safeStringifyArg).join(" ");
  }
  function safeStringifyArg(a2) {
    if (typeof a2 === "string") return a2;
    let json;
    try {
      json = JSON.stringify(a2);
    } catch {
      json = void 0;
    }
    if (json && json !== "{}") return json;
    const asError = errorLike(a2);
    if (asError) return `${asError.name}: ${asError.message}`;
    return json ?? String(a2);
  }
  function initLongTasks() {
    if (typeof PerformanceObserver === "undefined") return;
    try {
      const observer = new PerformanceObserver((list) => {
        if (!config2.longTasks) return;
        for (const entry of list.getEntries()) {
          if (entry.duration > 50) {
            const raw = entry;
            const scripts = Array.isArray(raw.scripts) ? raw.scripts : [];
            const top = scripts[0];
            const sourceURL = typeof top?.sourceURL === "string" ? scrubUrl(top.sourceURL, queryParamsAllowlist2) : "";
            const sourceFn = typeof top?.sourceFunctionName === "string" ? top.sourceFunctionName : "";
            const rawInvoker = typeof top?.invoker === "string" ? top.invoker : "";
            const invoker = /^https?:\/\//.test(rawInvoker) ? scrubUrl(rawInvoker, queryParamsAllowlist2) : rawInvoker;
            const attribution = sourceURL ? `${sourceFn || "anonymous"} (${sourceURL.split("/").pop()})` : void 0;
            const data = {
              duration: Math.round(entry.duration)
            };
            if (invoker) data.invoker = invoker;
            if (sourceURL) data.source_url = sourceURL;
            if (sourceFn) data.source_function = sourceFn;
            addBreadcrumb({
              timestamp: Date.now(),
              category: "long_task",
              message: attribution ? `Main thread blocked for ${Math.round(entry.duration)}ms by ${attribution}` : `Main thread blocked for ${Math.round(entry.duration)}ms`,
              data
            });
          }
        }
      });
      observer.observe({ type: "long-animation-frame", buffered: true });
      cleanups.push(() => observer.disconnect());
      return;
    } catch {
    }
    try {
      const observer = new PerformanceObserver((list) => {
        if (!config2.longTasks) return;
        for (const entry of list.getEntries()) {
          if (entry.duration > 50) {
            addBreadcrumb({
              timestamp: Date.now(),
              category: "long_task",
              message: `Main thread blocked for ${Math.round(entry.duration)}ms`,
              data: { duration: Math.round(entry.duration) }
            });
          }
        }
      });
      observer.observe({ entryTypes: ["longtask"] });
      cleanups.push(() => observer.disconnect());
    } catch {
    }
  }
  var maxScrollPercent = 0;
  var lastScrollUrl = "";
  function getScrollPercent(target) {
    if (target && target instanceof HTMLElement && target !== document.documentElement && target !== document.body) {
      const totalHeight = target.scrollHeight;
      const visibleHeight = target.clientHeight;
      if (totalHeight <= visibleHeight) return 100;
      return Math.min(100, Math.round((target.scrollTop + visibleHeight) / totalHeight * 100));
    }
    const docHeight = Math.max(
      document.documentElement.scrollHeight,
      document.body.scrollHeight
    );
    const viewportHeight = window.innerHeight;
    if (docHeight <= viewportHeight) return 100;
    const scrollTop = window.scrollY || document.documentElement.scrollTop;
    return Math.min(100, Math.round((scrollTop + viewportHeight) / docHeight * 100));
  }
  function flushScrollDepth() {
    if (config2.scrollDepth && maxScrollPercent > 0 && lastScrollUrl) {
      const url = scrubUrl(lastScrollUrl, queryParamsAllowlist2);
      addBreadcrumb({
        timestamp: Date.now(),
        category: "scroll_depth",
        message: `${maxScrollPercent}% of ${url}`,
        data: { percent: maxScrollPercent, url }
      });
    }
    maxScrollPercent = 0;
    lastScrollUrl = location.href;
  }
  function initScrollDepth() {
    lastScrollUrl = location.href;
    let throttleTimer = null;
    let lastScrollTarget = null;
    const scrollHandler = (e2) => {
      if (!config2.scrollDepth) return;
      lastScrollTarget = e2.target;
      if (throttleTimer) return;
      throttleTimer = setTimeout(() => {
        throttleTimer = null;
        const pct = getScrollPercent(lastScrollTarget);
        if (pct > maxScrollPercent) maxScrollPercent = pct;
      }, 200);
    };
    document.addEventListener("scroll", scrollHandler, { capture: true, passive: true });
    onBeforeNavigation(flushScrollDepth);
    const offVis = onVisibilityChange((state) => {
      if (state === "hidden") flushScrollDepth();
    });
    cleanups.push(
      () => document.removeEventListener("scroll", scrollHandler, { capture: true }),
      offVis
    );
  }
  function initVisibility() {
    const off = onVisibilityChange((state) => {
      addBreadcrumb({
        timestamp: Date.now(),
        category: "visibility",
        message: `Tab became ${state}`,
        data: { state }
      });
    });
    cleanups.push(off);
  }
  function initConnectivity() {
    const off = onConnectivityChange((state) => {
      addBreadcrumb({
        timestamp: Date.now(),
        category: "connectivity",
        message: `Browser went ${state}`,
        data: { state }
      });
    });
    cleanups.push(off);
  }
  function initTabLifecycle() {
    addBreadcrumb({
      timestamp: Date.now(),
      category: "tab",
      message: "Tab opened",
      data: { event: "open" }
    });
    const off = onPageHide(() => {
      addBreadcrumb({
        timestamp: Date.now(),
        category: "tab",
        message: "Tab closed",
        data: { event: "close" }
      });
    });
    cleanups.push(off);
  }
  function destroyBreadcrumbs() {
    const pendingCleanups = cleanups;
    cleanups = [];
    for (const fn of pendingCleanups) attemptCleanup("breadcrumb collector", fn);
    if (navigationHookInstalled) {
      for (const method of NAV_METHODS) {
        attemptCleanup("history patch", () => {
          const current = history[method];
          if (current.__appsignalOrig) history[method] = current.__appsignalOrig;
        });
      }
      if (popstateHandler) {
        attemptCleanup("popstate listener", () => window.removeEventListener("popstate", popstateHandler));
        popstateHandler = null;
      }
      navigationHookInstalled = false;
    }
    preNavListeners = [];
    postNavListeners = [];
    resourceTimings = [];
    pendingTimingEnrichments = [];
    resourceObserverInstalled = false;
    recentClicks = [];
    sessionBuffer = new RingBuffer(SESSION_BUFFER_CAPACITY);
    errorBuffer = new RingBuffer(ERROR_BUFFER_CAPACITY);
    beforeBreadcrumbHook = void 0;
    hasLoggedHookFailure2 = false;
  }

  // src/index.ts
  var clientConfig = null;
  var resolved = null;
  var flushTimer = null;
  var initialized = false;
  var lifecycleUnsubscribers = [];
  var FLUSH_INTERVAL_MS = 3e4;
  function init(config3) {
    if (initialized) return;
    try {
      if (config3.active === false) return;
      clientConfig = config3;
      resolved = resolveConfig(config3);
      const endpoint = resolveEndpoint(config3);
      initTransport(endpoint, config3.key);
      startCollection(endpoint);
    } catch (error) {
      detachAll();
      logError("init failed; the SDK is inactive", error);
      return;
    }
    initialized = true;
  }
  var setUser2 = /* @__PURE__ */ guard("setUser", (user) => {
    setUser(user);
  });
  var clearUser2 = /* @__PURE__ */ guard("clearUser", () => {
    clearUser();
  });
  var setTags2 = /* @__PURE__ */ guard("setTags", (tags) => {
    setTags(tags);
  });
  var clearTags2 = /* @__PURE__ */ guard("clearTags", () => {
    clearTags();
  });
  var endSession2 = /* @__PURE__ */ guard("endSession", () => {
    try {
      touchActivity();
      flushEvents({ beacon: true });
    } finally {
      endSession();
    }
  });
  var captureError = /* @__PURE__ */ guard("captureError", (error, context) => {
    reportError(error, context);
  });
  var addBreadcrumb2 = /* @__PURE__ */ guard("addBreadcrumb", (breadcrumb) => {
    addManualBreadcrumb(breadcrumb);
  });
  var setRouteTemplate2 = /* @__PURE__ */ guard("setRouteTemplate", (template) => {
    setRouteTemplate(template);
  });
  var flush = /* @__PURE__ */ guard("flush", () => {
    flushEvents();
  });
  var destroy = /* @__PURE__ */ guard("destroy", () => {
    try {
      flushEvents({ beacon: true });
    } finally {
      initialized = false;
      detachAll();
      attemptCleanup("session", endSession);
    }
  });
  function guard(name, fn) {
    return (...args) => {
      if (!initialized) return;
      try {
        fn(...args);
      } catch (error) {
        logError(`${name} failed`, error);
      }
    };
  }
  function detachAll() {
    attemptCleanup("collection", stopCollection);
    attemptCleanup("session tracking", stopSessionTracking);
    attemptCleanup("transport", destroyTransport);
    clientConfig = null;
    resolved = null;
  }
  function resolveEndpoint(config3) {
    if (config3.endpoint) return config3.endpoint.replace(/\/$/, "");
    return location.origin;
  }
  function startCollection(endpoint) {
    const cfg = resolved;
    setPathRedactions(cfg.privacy.redactPaths);
    initSession(cfg.session.inactivityTimeoutMs, cfg.privacy.queryParamsAllowlist);
    initNetworkHook();
    initBreadcrumbs(
      cfg.breadcrumbs,
      [endpoint + EVENTS_PATH, endpoint + ERROR_PATH],
      cfg.privacy.queryParamsAllowlist,
      cfg.privacy.networkBlocklist,
      cfg.privacy.dom,
      clientConfig?.beforeBreadcrumb
    );
    initErrors(
      cfg.errors,
      cfg.privacy.queryParamsAllowlist,
      clientConfig?.appVersion,
      clientConfig?.beforeError,
      cfg.serviceName,
      cfg.privacy.networkBlocklist
    );
    if (clientConfig?.tracePropagationTargets?.length) {
      initTracing(clientConfig.tracePropagationTargets, cfg.serviceName);
      lifecycleUnsubscribers.push(onAfterRequest(reportRequestError));
    }
    initVitals(cfg.privacy.queryParamsAllowlist);
    if (cfg.session.enabled) {
      flushTimer = setInterval(() => flushEvents({ includeVitals: false }), FLUSH_INTERVAL_MS);
    }
    lifecycleUnsubscribers.push(
      onVisibilityChange((state) => {
        if (state === "hidden") flushEvents({ beacon: true });
      })
    );
    lifecycleUnsubscribers.push(
      onPageHide((persisted) => {
        if (!persisted && initialized) flushEvents({ beacon: true });
      })
    );
    const routeKey = () => location.pathname + location.hash;
    let lastRouteKey = routeKey();
    const onNavigation = () => {
      const key = routeKey();
      if (key === lastRouteKey) return;
      lastRouteKey = key;
      flushEvents();
      markVitalsNavigation();
    };
    onAfterNavigation(onNavigation);
    const onHashChange = () => {
      if (location.hash.startsWith("#/") || location.hash.startsWith("#!/")) onNavigation();
    };
    window.addEventListener("hashchange", onHashChange);
    lifecycleUnsubscribers.push(() => window.removeEventListener("hashchange", onHashChange));
  }
  function stopCollection() {
    attemptCleanup("tracing", destroyTracing);
    attemptCleanup("breadcrumbs", destroyBreadcrumbs);
    attemptCleanup("errors", destroyErrors);
    attemptCleanup("vitals", destroyVitals);
    attemptCleanup("network hook", destroyNetworkHook);
    attemptCleanup("path redactions", () => setPathRedactions([]));
    if (flushTimer) {
      const timer = flushTimer;
      flushTimer = null;
      attemptCleanup("flush timer", () => clearInterval(timer));
    }
    const unsubscribers = lifecycleUnsubscribers;
    lifecycleUnsubscribers = [];
    for (const unsub of unsubscribers) attemptCleanup("lifecycle subscription", unsub);
    attemptCleanup("lifecycle", destroyLifecycle);
  }
  function flushEvents({
    beacon = false,
    includeVitals = true
  } = {}) {
    if (!initialized) return;
    const sendSessionStream = resolved.session.enabled;
    const breadcrumbs = sendSessionStream ? drainBreadcrumbs() : [];
    if (includeVitals) finalizeRouteVitals();
    const vitals = includeVitals ? drainVitals() : [];
    if (breadcrumbs.length === 0 && vitals.length === 0) return;
    const payload = {
      type: "events",
      session: getSessionContext(),
      breadcrumbs,
      vitals,
      app_version: clientConfig?.appVersion
    };
    if (beacon) {
      sendBeaconEvents(payload);
    } else {
      sendEvents(payload);
    }
  }
  return __toCommonJS(index_exports);
})();
if(typeof module!=='undefined')module.exports=AppsignalBrowser;
