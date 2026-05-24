(function () {
  const STORAGE_KEY = "plantTradeAdminCatalogData";

  const DEFAULT_TYPES = [
    {
      id: "type-grafted",
      name: "Grafted",
      description:
        "Two plants are joined together, usually a rootstock and scion, so they grow as one and keep the traits of a proven parent tree.",
      bestFor: "Early and predictable harvests.",
      maturityTime: "1 - 2 Years",
    },
    {
      id: "type-marcotted",
      name: "Marcotted",
      description:
        "A branch is rooted while still attached to the parent plant, then separated and planted as an exact copy of the parent tree.",
      bestFor: "Identical fruit quality.",
      maturityTime: "1 - 2 Years",
    },
    {
      id: "type-seed-grown",
      name: "Seed-Grown",
      description:
        "Grown directly from seeds, producing hardy plants with naturally developed root systems.",
      bestFor: "Long-term growers and budget buyers.",
      maturityTime: "3 - 10 Years",
    },
    {
      id: "type-budded",
      name: "Budded",
      description:
        "A single bud from a desired variety is inserted into a rootstock for uniform nursery propagation at scale.",
      bestFor: "Mass production and commercial farms.",
      maturityTime: "1 - 3 Years",
    },
    {
      id: "type-cutting",
      name: "Cutting",
      description:
        "Propagated from healthy stems or branches to clone the parent plant and establish quickly in containers or nursery bags.",
      bestFor: "Fast-rooting ornamentals and compact nursery production.",
      maturityTime: "1 - 2 Years",
    },
  ];

  const LEGACY_ADMIN_DEFAULTS = {
    Grafted: {
      description:
        "Combines a selected scion with a strong rootstock for reliable fruit quality.",
      bestFor: "Fruit-bearing trees needing earlier harvests",
      maturityTime: "2-3 years",
    },
    Marcotted: {
      description:
        "Air-layered from mature branches to clone the parent plant with strong fidelity.",
      bestFor: "Woody fruit trees with proven parent stock",
      maturityTime: "1-2 years",
    },
    "Seed-Grown": {
      description:
        "Raised from seed for vigorous roots and adaptable field performance.",
      bestFor: "Large-scale growing and rootstock production",
      maturityTime: "4-6 years",
    },
    Budded: {
      description:
        "Uses a single bud from a selected cultivar to preserve desired plant traits.",
      bestFor: "Citrus and fruit trees requiring uniform quality",
      maturityTime: "2-3 years",
    },
    Cutting: {
      description:
        "Propagated from stem or branch cuttings under controlled rooting conditions.",
      bestFor: "Fast-multiplying ornamentals and easy-rooting species",
      maturityTime: "1-2 years",
    },
  };

  const DEFAULT_TYPE_MAP = DEFAULT_TYPES.reduce((map, item) => {
    map[item.name] = item;
    return map;
  }, {});

  function cloneData(value) {
    return JSON.parse(JSON.stringify(value));
  }

  function normalizeText(value) {
    return String(value ?? "").trim();
  }

  function normalizeTypeEntry(item, index) {
    const incomingName = normalizeText(item && item.name);
    const fallback = DEFAULT_TYPE_MAP[incomingName] || {};

    return {
      id: normalizeText(item && item.id) || fallback.id || `type-${index + 1}`,
      name: incomingName || fallback.name || "",
      description:
        normalizeText(item && item.description) || fallback.description || "",
      bestFor:
        normalizeText(item && (item.bestFor ?? item.target)) ||
        fallback.bestFor ||
        "",
      maturityTime:
        normalizeText(item && item.maturityTime) ||
        fallback.maturityTime ||
        "",
    };
  }

  function isLegacyDefaultSet(items) {
    if (!Array.isArray(items) || items.length !== DEFAULT_TYPES.length) {
      return false;
    }

    const itemMap = items.reduce((map, item) => {
      if (item && item.name) {
        map[item.name] = item;
      }

      return map;
    }, {});

    return DEFAULT_TYPES.every((item) => {
      const current = itemMap[item.name];
      const legacy = LEGACY_ADMIN_DEFAULTS[item.name];

      return (
        current &&
        legacy &&
        normalizeText(current.description) === legacy.description &&
        normalizeText(current.bestFor) === legacy.bestFor &&
        normalizeText(current.maturityTime) === legacy.maturityTime
      );
    });
  }

  function resolveTypes(rawTypes) {
    if (!Array.isArray(rawTypes)) {
      return cloneData(DEFAULT_TYPES);
    }

    const normalized = rawTypes
      .map(normalizeTypeEntry)
      .filter((item) => item.name);

    if (!normalized.length) {
      return [];
    }

    const missingGuideData = normalized.every(
      (item) => !item.bestFor && !item.maturityTime,
    );

    if (missingGuideData || isLegacyDefaultSet(normalized)) {
      return cloneData(DEFAULT_TYPES);
    }

    return normalized;
  }

  function getStoredTypes() {
    try {
      const stored = window.localStorage.getItem(STORAGE_KEY);
      if (!stored) {
        return cloneData(DEFAULT_TYPES);
      }

      const parsed = JSON.parse(stored);
      return resolveTypes(parsed && parsed.types);
    } catch (error) {
      return cloneData(DEFAULT_TYPES);
    }
  }

  function getTypeMap(rawTypes) {
    const resolved = arguments.length ? resolveTypes(rawTypes) : getStoredTypes();

    return resolved.reduce((map, item) => {
      map[item.name] = item;
      return map;
    }, {});
  }

  window.PlantTradeTypeGuide = {
    storageKey: STORAGE_KEY,
    getDefaultTypes: function () {
      return cloneData(DEFAULT_TYPES);
    },
    resolveTypes,
    getStoredTypes,
    getTypeMap,
  };
})();
