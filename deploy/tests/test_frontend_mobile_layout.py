import re
import unittest
from pathlib import Path


ROOT = Path(__file__).resolve().parents[2]


def read(relative: str) -> str:
    return (ROOT / relative).read_text(encoding="utf-8")


def z_index(text: str, selector: str) -> int:
    values = []
    for block in re.finditer(rf"{re.escape(selector)}\s*\{{(?P<body>.*?)\n\}}", text, re.S):
        match = re.search(r"z-index:\s*(\d+)", block.group("body"))
        if match:
            values.append(int(match.group(1)))
    if not values:
        raise AssertionError(f"z-index not found: {selector}")
    return max(values)


class FrontendMobileLayoutTest(unittest.TestCase):
    def test_closed_map_drawer_cannot_cover_bottom_navigation(self):
        drawer = read("resources/js/components/map/MapNodeDrawer.vue")
        nav = read("resources/js/components/MobileBottomNav.vue")

        self.assertIn(':aria-hidden="!store.selectedNodeId"', drawer)
        self.assertIn(':inert="!store.selectedNodeId"', drawer)
        self.assertIn("visibility: hidden;", drawer)
        self.assertIn("pointer-events: none;", drawer)
        self.assertIn(
            "translateY(calc(100% + var(--bottom-nav-height) + var(--safe-bottom) + 24px))",
            drawer,
        )
        self.assertGreater(
            z_index(nav, ".mobile-bottom-nav"),
            z_index(drawer, ".drawer"),
        )

    def test_mapping_is_fullscreen_and_leaflet_is_isolated(self):
        app = read("resources/js/App.vue")
        page = read("resources/js/pages/NetworkMapPage.vue")
        canvas = read("resources/js/components/map/MapCanvas.vue")

        self.assertIn("netsight-app--mapping", app)
        self.assertIn("height: 100dvh;", app)
        self.assertIn(
            "padding-bottom: calc(var(--bottom-nav-height) + var(--safe-bottom));",
            page,
        )
        self.assertIn("isolation: isolate;", canvas)

    def test_closed_sidebar_and_monitor_sheet_are_inert(self):
        sidebar = read("resources/js/components/SidebarNav.vue")
        monitor = read("resources/js/components/RouterInterfaceViewer.vue")

        self.assertIn("visibility: hidden;", sidebar)
        self.assertIn("pointer-events: none;", sidebar)
        self.assertIn("visibility: hidden;", monitor)
        self.assertIn("pointer-events: none;", monitor)
        self.assertIn(
            "translateY(calc(100% + var(--safe-bottom) + 24px))",
            monitor,
        )


if __name__ == "__main__":
    unittest.main()
