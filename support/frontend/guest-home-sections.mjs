// Reviewed Phase 6 source spans. A changed span is retained until explicitly reviewed.
export const guestHomeSections = {
    "css": [
        {
            "name": "workspace-shell",
            "start": "/* Premium role-aware workspaces — independent sidebar and content scroll.",
            "end": "/* Accessible account dropdown shared across all four workspaces. */",
            "sha256": "5dfc479f70ed95d1f0721a170c56a9534a83c07b2551f6f1b1c2ede9fd2cf6c8"
        },
        {
            "name": "builder-studio",
            "start": "/* Builder Studio - independent public layout. All toolbars use transparent controls. */",
            "end": "/* Keep uploaded video previews contained inside the public showcase. */",
            "sha256": "80f94d11fa2a67133e3e74ac5b12f8768f5d54e8779638ca502fbd5f0c122933"
        },
        {
            "name": "builder-landing",
            "start": "/* Builder Studio landing only: trustworthy, focused introductory hero and help. */",
            "end": "/* Published screenshot gallery (only independently approved, owner-scoped assets). */",
            "sha256": "3881ef70d58c1b2849fda09bd5fa3cebd1493a76cfdb3365de44e9ea588c53ec"
        },
        {
            "name": "builder-private-gallery",
            "start": "/* Builder Studio: compact licensing, terms acceptance, screenshot gallery and private originals. */",
            "end": "/* Shared accessible dialog centering across storefront and all workspaces.",
            "sha256": "41008ebc33cd4983213585af9944e31f688f446e0f0c63b6d82ea3242223b568"
        },
        {
            "name": "license-workspaces",
            "start": "/* Product-backed license manager — compact admin, creator and account workspaces. */",
            "end": "/* Read-only published licensing details for Builder Studio and owned account records. */",
            "sha256": "26d1fde1d46c4e968ee9b9fa598c6c527e0534b1b54b2ddcbb3a4ead0259fed0"
        },
        {
            "name": "knowledge-editor",
            "start": "/* Knowledge Builder — fit the editorial form and publication sidebar to the admin workspace. */",
            "end": "/* Shared row actions: one accessible vertical ellipsis style across workspaces. */",
            "sha256": "e853ae80f4bbb0ed88a84cdcedfff47355ef7b10a84152e2a7aa7854b02e6c37"
        },
        {
            "name": "user-manager",
            "start": "/* User Manager v2 — dedicated premium CRUD, private profiles and ownership transfer. */",
            "end": "/* Trust & Safety: manual account review, separate from email confirmation */",
            "sha256": "48a7d9ff5792b0ee4aac18242df33de58afc9b993234b48f6fd95b15ff2839ce"
        },
        {
            "name": "badge-manager",
            "start": "/* Creator Badge Manager v2 — compact audited user table / native accessible dialogs. */",
            "end": ".creator-badge-row--badge .creator-badge{padding:5px;border-radius:50%;gap:0}",
            "sha256": "a8b1264f6d8f02189742993d6431c266176205f484ce28227cc39565b4747916"
        }
    ],
    "js": [
        {
            "name": "workspace-menus-and-sidebar",
            "start": "/* Unified native top-layer row actions. Position beside the actual trigger to",
            "end": "/* The real category grid uses native <details>, with convenient dismissal.",
            "sha256": "c6daedd956ee53d79522f38705122825373eef4a69cec073e08d9c142dbc0611"
        },
        {
            "name": "builder-and-license-editor",
            "start": "/* Builder Studio: rich editing, secure featured-media selection and URL sharing. */",
            "end": "/* Policy Center: accessible toolbar, secure server-sanitized editor and notices. */",
            "sha256": "eeec885c127b74f94edb0d81623582eef5756f2e2e75a6628e50d7dcd034a2cf",
            "reviewedAlternateSha256": ["8cf2ee212cd5346ebd10c2bb111d0a3f1989cd3c7eea99f038fd4b1ea0318234"]
        },
        {
            "name": "post-media-editor",
            "start": "/* Post Builder: one progressive featured-media workspace. Uploaded objects",
            "end": "/* Public article sharing: native sharing on supported devices, secure copy fallback. */",
            "sha256": "42faeeef7b1b776cac6dbb7ce093c7aa26a824698ed6dbb44368fb8ceef6131f"
        },
        {
            "name": "admin-feature-and-badge-actions",
            "start": "/* Admin-only Featured state toggle. Keep the serialized value unambiguous",
            "end": "// Blog card video posters: seek to an actual frame without autoplay.",
            "sha256": "6d6ba8525017f21bea8acb1963a725041607051d3add491f86f2cea6700632cb"
        }
    ]
};
