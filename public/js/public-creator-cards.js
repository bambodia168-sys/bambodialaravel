(() => {
  const badges = [...document.querySelectorAll('[data-creator-badges]')];
  if (!badges.length) return;
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const states = new Map();
  const measuredTargets = new Map();
  const active = new Set();
  const pending = new Set();
  let framePending = false;

  // Read every dirty group's geometry before changing any DOM or styles.
  // Hidden cards, fitting rows and reduced-motion users need no visual copy.
  function refresh(groups) {
    const measurements = Array.from(groups, (state) => {
      const available = state.badges.clientWidth;
      if (!available || reducedMotion.matches) return { state, overflowing: false, width: 0 };
      const padding = parseFloat(getComputedStyle(state.row).paddingInlineEnd) || 0;
      const width = state.row.getBoundingClientRect().width - padding;
      return { state, overflowing: width > available + 1, width };
    });
    for (const { state, overflowing, width } of measurements) {
      if (overflowing && !state.copy) {
        const copy = state.row.cloneNode(true);
        copy.setAttribute('data-creator-badge-copy', '');
        copy.setAttribute('aria-hidden', 'true');
        copy.inert = true;
        copy.querySelectorAll('.creator-badge-tooltip').forEach((tooltip) => tooltip.remove());
        state.track.append(copy);
        state.copy = copy;
      }
      if (state.overflowing !== overflowing) {
        state.badges.toggleAttribute('data-overflowing', overflowing);
        state.overflowing = overflowing;
      }
      if (overflowing) {
        const duration = `${Math.max(12, width / 24)}s`;
        if (state.duration !== duration) {
          state.track.style.setProperty('--badge-duration', duration);
          state.duration = duration;
        }
      }
    }
  }

  function flush() {
    framePending = false;
    const groups = [...pending];
    pending.clear();
    refresh(groups);
  }

  function schedule(groups) {
    for (const state of groups) pending.add(state);
    if (!pending.size || framePending) return;
    framePending = true;
    if (typeof window.requestAnimationFrame === 'function') window.requestAnimationFrame(flush);
    else flush();
  }

  // One observer serves all activated groups, batching both container and
  // original row size changes. A hidden card is activated when it approaches
  // the viewport (including after a responsive breakpoint change).
  const sizeObserver = typeof window.ResizeObserver === 'function'
    ? new window.ResizeObserver(entries => {
      schedule(entries.map(entry => measuredTargets.get(entry.target)).filter(Boolean));
    })
    : null;
  const proximityObserver = typeof window.IntersectionObserver === 'function'
    ? new window.IntersectionObserver(entries => {
      const groups = [];
      for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        const state = states.get(entry.target);
        if (state && activate(state)) groups.push(state);
      }
      schedule(groups);
    }, { rootMargin: '400px 0px' })
    : null;

  function activate(state) {
    if (active.has(state)) return false;
    active.add(state);
    proximityObserver?.unobserve(state.badges);
    measuredTargets.set(state.badges, state);
    measuredTargets.set(state.row, state);
    sizeObserver?.observe(state.badges);
    sizeObserver?.observe(state.row);
    return true;
  }

  for (const group of badges) {
    const rail = group.querySelector('.public-creator-badge-rail');
    const track = group.querySelector('.public-creator-badge-track');
    const row = track?.firstElementChild;
    if (!rail || !track || !row || group.hasAttribute('data-ready')) continue;
    const state = { badges: group, rail, track, row };
    states.set(group, state);

    // Establish the existing accessible single-row geometry immediately; the
    // expensive copy and layout reads only happen near the viewport.
    group.setAttribute('data-ready', '');
    proximityObserver?.observe(group);

    const prepareForInteraction = () => {
      if (activate(state)) refresh([state]);
      else if (pending.delete(state)) refresh([state]);
    };
    rail.addEventListener('pointerenter', prepareForInteraction, { passive: true });
    rail.addEventListener('focusin', (event) => {
      prepareForInteraction();
      event.target.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    });
    rail.addEventListener('focusout', (event) => {
      if (!rail.contains(event.relatedTarget)) rail.scrollLeft = 0;
    });
  }

  if (!sizeObserver) window.addEventListener('resize', () => schedule(active), { passive: true });
  reducedMotion.addEventListener('change', () => schedule(active));

  // Compatibility fallback for browsers without IntersectionObserver.
  // It initializes once after paint, even if animation frames are paused.
  if (!proximityObserver) {
    let prepared = false;
    const prepareAll = () => {
      if (prepared) return;
      prepared = true;
      const groups = [...states.values()].filter(activate);
      refresh(groups);
    };
    if (typeof window.requestAnimationFrame === 'function') {
      window.requestAnimationFrame(() => window.requestAnimationFrame(prepareAll));
      window.setTimeout(prepareAll, 250);
    } else prepareAll();
  }
})();

// Local interactions remain available immediately. Use one outside-pointer
// and Escape handler only when location disclosures exist, instead of one per
// card scanning closed tooltips on every document-level event.
(() => {
  const openLocations = new Map();
  const locations = document.querySelectorAll('[data-creator-location]');
  if (!locations.length) return;
  locations.forEach((location) => {
    const trigger = location.querySelector('button');
    const detail = location.querySelector('[role="tooltip"]');
    if (!trigger || !detail) return;
    const show = (visible) => {
      detail.hidden = !visible;
      trigger.setAttribute('aria-expanded', String(visible));
      if (visible) openLocations.set(location, show);
      else openLocations.delete(location);
    };

    location.addEventListener('pointerenter', (event) => {
      if (event.pointerType !== 'touch') show(true);
    });
    location.addEventListener('pointerleave', (event) => {
      if (event.pointerType !== 'touch' && !trigger.matches(':focus-visible')) show(false);
    });
    trigger.addEventListener('focus', () => {
      if (trigger.matches(':focus-visible')) show(true);
    });
    trigger.addEventListener('blur', () => {
      if (!location.matches(':hover')) show(false);
    });
    trigger.addEventListener('click', (event) => {
      show(event.pointerType === 'mouse' || detail.hidden);
    });
  });

  document.addEventListener('pointerdown', (event) => {
    for (const [location, show] of openLocations) {
      if (!location.contains(event.target)) show(false);
    }
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') for (const show of openLocations.values()) show(false);
  });
})();
