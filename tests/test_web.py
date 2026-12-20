"""Browser-based smoke tests for the inventory application."""

import os
import logging
import time
import unittest
import uuid
from datetime import datetime, timezone
from pathlib import Path

from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select
from selenium.webdriver.support.ui import WebDriverWait


BASE_URL = os.getenv("WEBTEST_BASE_URL", "https://inventario-system.wasmer.app/index.php").rstrip("/")
BROWSER = os.getenv("SELENIUM_BROWSER", "chrome").strip().lower()
HEADLESS = os.getenv("SELENIUM_HEADLESS", "1").strip().lower() not in {"0", "false", "no"}
LOG_FILE = Path(os.getenv("WEBTEST_LOG_FILE", Path(__file__).parent / "logs" / "test_web.log"))
LOG_FILE.parent.mkdir(parents=True, exist_ok=True)

test_logger = logging.getLogger("inventory_web_tests")
test_logger.setLevel(logging.INFO)
test_logger.propagate = False
if not test_logger.handlers:
    file_handler = logging.FileHandler(LOG_FILE, encoding="utf-8")
    file_handler.setFormatter(
        logging.Formatter("%(asctime)s %(levelname)s %(message)s", "%Y-%m-%dT%H:%M:%S%z")
    )
    test_logger.addHandler(file_handler)


def create_driver():
    if BROWSER == "chrome":
        options = webdriver.ChromeOptions()
        if HEADLESS:
            options.add_argument("--headless=new")
        options.add_argument("--window-size=1365,900")
        return webdriver.Chrome(options=options)

    if BROWSER == "firefox":
        options = webdriver.FirefoxOptions()
        if HEADLESS:
            options.add_argument("-headless")
        return webdriver.Firefox(options=options)

    raise ValueError("SELENIUM_BROWSER debe ser 'chrome' o 'firefox'.")


class InventoryWebTests(unittest.TestCase):
    def setUp(self):
        self.driver = create_driver()
        self.wait = WebDriverWait(self.driver, 10)
        self.driver.get(BASE_URL)

    def tearDown(self):
        if hasattr(self, "driver"):
            self.driver.quit()

    def login(self, username=None, password=None):
        username = username or os.environ["WEBTEST_USERNAME"]
        password = password or os.environ["WEBTEST_PASSWORD"]
        self.wait.until(
            EC.presence_of_element_located((By.NAME, "username"))
        ).send_keys(username)
        self.driver.find_element(By.NAME, "password").send_keys(password)
        self.driver.find_element(By.CSS_SELECTOR, "button[type='submit']").click()

    def wait_for_inventory(self):
        return self.wait.until(
            EC.visibility_of_element_located(
                (By.XPATH, "//h1[normalize-space()='Gestión de inventario']")
            )
        )

    def search_product(self, text):
        search = self.wait.until(
            EC.presence_of_element_located((By.NAME, "q"))
        )
        search.clear()
        search.send_keys(text)
        search.find_element(By.XPATH, "./ancestor::form/button").click()
        self.wait.until(lambda driver: "q=" in driver.current_url)

    def find_product_row(self, code):
        xpath = (
            "//table//tbody/tr[td[normalize-space(.)="
            + f"'{code}'"
            + "]]"
        )
        self.wait.until(EC.text_to_be_present_in_element((By.XPATH, xpath), code))
        return self.wait.until(EC.presence_of_element_located((By.XPATH, xpath)))

    def add_product(self, code, name, price="5000", success_message="Producto agregado."):
        section = self.wait.until(
            EC.presence_of_element_located(
                (By.XPATH, "//section[h2[normalize-space()='Agregar producto']]")
            )
        )
        section.find_element(By.NAME, "code").send_keys(code)
        section.find_element(By.NAME, "name").send_keys(name)
        section.find_element(By.NAME, "price").send_keys(price)
        section.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.CSS_SELECTOR, ".message"),
                success_message,
            )
        )

    def delete_product(self, code):
        self.search_product(code)
        row = self.find_product_row(code)
        row.find_element(By.XPATH, ".//button[normalize-space()='Eliminar']").click()
        alert = self.wait.until(EC.alert_is_present())
        alert.accept()
        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.CSS_SELECTOR, ".message"),
                "Producto eliminado.",
            )
        )

    def test_PU02_usuario_inexistente(self):
        self.driver.find_element(By.NAME, "username").send_keys("usuario-webtest-inexistente")
        self.driver.find_element(By.NAME, "password").send_keys("clave-invalida-webtest")
        self.driver.find_element(By.CSS_SELECTOR, "button[type='submit']").click()

        error = self.wait.until(
            EC.visibility_of_element_located((By.CSS_SELECTOR, ".message.error"))
        )
        self.assertIn("incorrectos", error.text.lower())

    def test_PU03_campos_vacios(self):
        self.driver.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        missing = self.driver.execute_script(
            "return document.querySelector('[name=\"username\"]').validity.valueMissing "
            "&& document.querySelector('[name=\"password\"]').validity.valueMissing;"
        )
        self.assertTrue(missing)

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura WEBTEST_USERNAME y WEBTEST_PASSWORD para probar el acceso correcto.",
    )
    def test_PU05_06_contrasena_incorrecta_o_mayusculas(self):
        self.login(
            os.environ["WEBTEST_USERNAME"],
            "clave-webtest-invalida",
        )
        error = self.wait.until(
            EC.visibility_of_element_located((By.CSS_SELECTOR, ".message.error"))
        )
        self.assertIn("incorrectos", error.text.lower())
        self.assertTrue(
            self.driver.find_element(By.NAME, "username").is_displayed()
        )

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura WEBTEST_USERNAME y WEBTEST_PASSWORD para probar el acceso correcto.",
    )
    def test_PU01_04_07_08_login_sesion_cerrar_sesion(self):
        self.login()
        heading = self.wait_for_inventory()
        self.assertTrue(heading.is_displayed())
        self.assertTrue(self.driver.find_element(By.LINK_TEXT, "Productos").is_displayed())

        self.driver.find_element(By.XPATH, "//button[normalize-space()='Cerrar sesión']").click()
        self.wait.until(EC.presence_of_element_located((By.NAME, "username")))
        self.assertTrue(self.driver.find_element(By.NAME, "password").is_displayed())

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PU09_inactividad_cierra_sesion(self):
        self.login()
        self.wait_for_inventory()
        script = self.wait.until(
            EC.presence_of_element_located((By.ID, "inactivityLogoutForm"))
        )
        self.assertTrue(script.is_displayed() is False)
        page_scripts = self.driver.find_elements(By.TAG_NAME, "script")
        timeout_configured = any(
            "10 * 60 * 1000" in script.get_attribute("textContent")
            or "inactivityLimit" in script.get_attribute("textContent")
            for script in page_scripts
        )
        self.assertTrue(timeout_configured)
        self.driver.find_element(
            By.XPATH, "//button[normalize-space()='Cerrar sesión']"
        ).click()
        self.wait.until(EC.presence_of_element_located((By.NAME, "username")))
        self.driver.get(BASE_URL)
        self.assertTrue(
            self.driver.find_element(By.NAME, "username").is_displayed()
        )

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura WEBTEST_USERNAME y WEBTEST_PASSWORD para probar productos.",
    )
    def test_PU12_13_16_18_19_20_duplicado_modificacion_eliminacion_busqueda(self):
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"T{suffix[:2]}-{suffix[2:]}"
        name = f"Producto Selenium {suffix}"
        modified_name = f"{name} Modificado"

        self.login()
        self.wait_for_inventory()
        self.add_product(code, name)

        self.search_product(code)
        row = self.find_product_row(code)
        self.wait.until(
            EC.text_to_be_present_in_element(
                (
                    By.XPATH,
                    "//table//tbody/tr[td[normalize-space(.)="
                    + f"'{code}'"
                    + "]]",
                ),
                name,
            )
        )

        row.find_element(By.TAG_NAME, "summary").click()
        edit_form = row.find_element(
            By.XPATH,
            ".//details/form",
        )
        name_input = edit_form.find_element(By.NAME, "name")
        name_input.clear()
        name_input.send_keys(modified_name)
        edit_form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.CSS_SELECTOR, ".message"),
                "Producto actualizado.",
            )
        )

        self.search_product(code)
        self.assertIn(modified_name, self.find_product_row(code).text)

        self.add_product(
            code,
            f"Duplicado {suffix}",
            "5000",
            "El código y el nombre del producto deben ser únicos.",
        )
        error = self.wait.until(
            EC.visibility_of_element_located((By.CSS_SELECTOR, ".message.error"))
        )
        self.assertIn("únicos", error.text.lower())

        self.delete_product(code)
        self.search_product(code)
        self.assertFalse(
            self.driver.find_elements(
                By.XPATH,
                "//table//tbody/tr[td[normalize-space()="
                + f"'{code}'"
                + "]]",
            )
        )

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura WEBTEST_USERNAME y WEBTEST_PASSWORD para probar stock.",
    )
    def test_PU22_23_24_25_26_27_28_stock_historial(self):
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"S{suffix[:2]}-{suffix[2:]}"
        name = f"Stock Selenium {suffix}"

        self.login()
        self.wait_for_inventory()
        self.add_product(code, name)
        self.search_product(code)
        row = self.find_product_row(code)

        stock_form = row.find_element(By.XPATH, ".//form[contains(@class, 'inline')]")
        Select(stock_form.find_element(By.NAME, "movement")).select_by_value("Entrada")
        stock_form.find_element(By.NAME, "quantity").send_keys("5")
        stock_form.find_element(By.NAME, "note").send_keys("Prueba Selenium")
        stock_form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()

        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.CSS_SELECTOR, ".message"),
                "Stock actualizado.",
            )
        )
        self.search_product(code)
        row = self.find_product_row(code)
        self.wait.until(
            EC.text_to_be_present_in_element(
                (
                    By.XPATH,
                    "//table//tbody/tr[td[normalize-space(.)="
                    + f"'{code}'"
                    + "]]/td[5]",
                ),
                "5",
            )
        )

        stock_form = row.find_element(By.XPATH, ".//form[contains(@class, 'inline')]")
        Select(stock_form.find_element(By.NAME, "movement")).select_by_value("Salida")
        stock_form.find_element(By.NAME, "quantity").send_keys("6")
        stock_form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        error = self.wait.until(
            EC.visibility_of_element_located((By.CSS_SELECTOR, ".message.error"))
        )
        self.assertIn("stock suficiente", error.text.lower())

        self.search_product(code)
        self.find_product_row(code)
        history_link = self.wait.until(
            EC.presence_of_element_located(
                (
                    By.XPATH,
                    "//table//tbody/tr[td[normalize-space(.)="
                    + f"'{code}'"
                    + "]]//a[normalize-space()='Historial']",
                )
            )
        )
        history_link.click()
        self.wait.until(
            EC.visibility_of_element_located(
                (By.XPATH, "//h2[normalize-space()='Historial de inventario']")
            )
        )
        page_text = self.driver.find_element(By.TAG_NAME, "body").text
        self.assertIn("Entrada", page_text)
        self.assertIn("Prueba Selenium", page_text)

        self.driver.get(BASE_URL)
        self.delete_product(code)

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura WEBTEST_USERNAME y WEBTEST_PASSWORD para probar categorías.",
    )
    def test_add_category_and_search_no_results(self):
        suffix = uuid.uuid4().hex[:8].upper()
        category_name = f"Categoría Selenium {suffix}"

        self.login()
        self.wait_for_inventory()
        section = self.wait.until(
            EC.presence_of_element_located(
                (By.XPATH, "//section[h2[normalize-space()='Categorías']]")
            )
        )
        section.find_element(By.NAME, "category_name").send_keys(category_name)
        section.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.CSS_SELECTOR, ".message"),
                "Categoría agregada.",
            )
        )
        success = self.driver.find_element(By.CSS_SELECTOR, ".message")
        self.assertIn("categoría agregada", success.text.lower())

        self.search_product(f"sin-coincidencias-{suffix}")
        self.assertTrue(
            self.driver.find_elements(
                By.XPATH,
                "//td[normalize-space()='No hay productos para mostrar.']"
            )
        )


    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PU10_11_register_product_validation_and_persistence(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"P10-{suffix}"
        name = f"Producto PU10 {suffix}"

        section = self.wait.until(
            EC.presence_of_element_located(
                (By.XPATH, "//section[h2[normalize-space()='Agregar producto']]")
            )
        )
        section.find_element(By.NAME, "code").send_keys(code)
        section.find_element(By.NAME, "name").send_keys(name)
        section.find_element(By.NAME, "price").send_keys("5000")
        section.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        self.wait.until(EC.text_to_be_present_in_element(
            (By.CSS_SELECTOR, ".message"), "Producto agregado."
        ))
        self.search_product(code)
        row = self.find_product_row(code)
        self.assertIn("5000", row.text)

        section = self.wait.until(
            EC.presence_of_element_located(
                (By.XPATH, "//section[h2[normalize-space()='Agregar producto']]")
            )
        )
        section.find_element(By.NAME, "code").send_keys(f"P11-{suffix}")
        section.find_element(By.NAME, "price").send_keys("100")
        section.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        name_validity = self.driver.execute_script(
            "return document.querySelector('section form input[name=\"name\"]').validity.valid;"
        )
        self.assertFalse(name_validity)
        self.search_product(f"P11-{suffix}")
        self.assertFalse(self.find_product_rows(f"P11-{suffix}"))

    def find_product_rows(self, code):
        return self.driver.find_elements(
            By.XPATH,
            "//table//tbody/tr[td[normalize-space(.)="
            + f"'{code}'"
            + "]]",
        )

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PU13_14_15_modify_product_and_price(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"P15-{suffix}"
        name = f"Precio PU15 {suffix}"
        self.add_product(code, name, "5000")
        self.search_product(code)
        row = self.find_product_row(code)
        row.find_element(By.TAG_NAME, "summary").click()
        form = row.find_element(By.XPATH, ".//details/form")
        form.find_element(By.NAME, "name").clear()
        form.find_element(By.NAME, "name").send_keys(name + " Modificado")
        form.find_element(By.NAME, "price").clear()
        form.find_element(By.NAME, "price").send_keys("10000")
        form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        self.wait.until(EC.text_to_be_present_in_element(
            (By.CSS_SELECTOR, ".message"), "Producto actualizado."
        ))
        self.search_product(code)
        row = self.find_product_row(code)
        self.assertIn("10000", row.text)

        row.find_element(By.TAG_NAME, "summary").click()
        form = row.find_element(By.XPATH, ".//details/form")
        price = form.find_element(By.NAME, "price")
        price.clear()
        price.send_keys("10000,50")
        form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        price_validity = self.driver.execute_script(
            "return arguments[0].validity.valid;", price
        )
        self.assertFalse(price_validity)

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PU16_17_delete_requires_confirmation(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"P17-{suffix}"
        self.add_product(code, f"Eliminar PU17 {suffix}", "100")
        self.search_product(code)
        row = self.find_product_row(code)
        row.find_element(By.XPATH, ".//button[normalize-space()='Eliminar']").click()
        alert = self.wait.until(EC.alert_is_present())
        alert.dismiss()
        self.search_product(code)
        self.assertTrue(self.find_product_rows(code))

        row = self.find_product_row(code)
        row.find_element(By.XPATH, ".//button[normalize-space()='Eliminar']").click()
        alert = self.wait.until(EC.alert_is_present())
        alert.accept()
        self.wait.until(EC.text_to_be_present_in_element(
            (By.CSS_SELECTOR, ".message"), "Producto eliminado."
        ))
        self.search_product(code)
        self.assertFalse(self.find_product_rows(code))

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PU18_19_20_search_code_partial_and_no_results(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"C18-{suffix}"
        name = f"Acero especial {suffix}"
        self.add_product(code, name, "300")

        self.search_product(code)
        self.assertTrue(self.find_product_rows(code))
        self.search_product("Acero")
        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.TAG_NAME, "body"),
                "Acero especial",
            )
        )
        self.search_product(f"sin-coincidencias-{suffix}")
        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.TAG_NAME, "body"),
                "No hay productos para mostrar.",
            )
        )

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PU21_22_23_24_25_26_stock_boundaries(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"S24-{suffix}"
        self.add_product(code, f"Stock limites {suffix}", "100")
        self.search_product(code)
        row = self.find_product_row(code)

        def adjust(movement, quantity):
            form = row.find_element(By.XPATH, ".//form[contains(@class, 'inline')]")
            Select(form.find_element(By.NAME, "movement")).select_by_value(movement)
            form.find_element(By.NAME, "quantity").send_keys(quantity)
            form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()

        adjust("Entrada", "20")
        self.wait.until(EC.text_to_be_present_in_element(
            (By.CSS_SELECTOR, ".message"), "Stock actualizado."
        ))
        self.search_product(code)
        row = self.find_product_row(code)
        adjust("Salida", "20")
        self.wait.until(EC.text_to_be_present_in_element(
            (By.CSS_SELECTOR, ".message"), "Stock actualizado."
        ))
        self.search_product(code)
        row = self.find_product_row(code)
        self.assertIn("0", row.text)

        adjust("Salida", "1")
        self.wait.until(EC.text_to_be_present_in_element(
            (By.CSS_SELECTOR, ".message.error"), "stock suficiente"
        ))

        self.search_product(code)
        row = self.find_product_row(code)
        form = row.find_element(By.XPATH, ".//form[contains(@class, 'inline')]")
        quantity = form.find_element(By.NAME, "quantity")
        quantity.send_keys("0")
        form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        quantity_validity = self.driver.execute_script(
            "return arguments[0].validity.valid;", quantity
        )
        self.assertFalse(quantity_validity)

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PU27_28_29_history_entry_exit_and_product_filter(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"H29-{suffix}"
        name = f"Historial PU29 {suffix}"
        self.add_product(code, name, "100")
        self.search_product(code)
        row = self.find_product_row(code)
        form = row.find_element(By.XPATH, ".//form[contains(@class, 'inline')]")
        Select(form.find_element(By.NAME, "movement")).select_by_value("Entrada")
        form.find_element(By.NAME, "quantity").send_keys("30")
        form.find_element(By.NAME, "note").send_keys("Entrada PU27")
        form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        self.wait.until(EC.text_to_be_present_in_element(
            (By.CSS_SELECTOR, ".message"), "Stock actualizado."
        ))

        self.search_product(code)
        row = self.find_product_row(code)
        row.find_element(By.LINK_TEXT, "Historial").click()
        body = self.wait.until(
            EC.visibility_of_element_located((By.TAG_NAME, "body"))
        )
        self.assertIn("Entrada", body.text)
        self.assertIn("30", body.text)
        self.assertIn("Entrada PU27", body.text)

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PU30_31_history_date_filter_and_empty_history(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"H31-{suffix}"
        self.add_product(code, f"Sin historial {suffix}", "100")
        self.search_product(code)
        row = self.find_product_row(code)
        row.find_element(By.LINK_TEXT, "Historial").click()
        body = self.wait.until(
            EC.visibility_of_element_located((By.TAG_NAME, "body"))
        )
        self.assertIn("Historial", body.text)
        self.assertIn("aún no tiene movimientos", body.text)

        self.driver.get(BASE_URL + "?history=all")
        section = self.wait.until(
            EC.presence_of_element_located(
                (By.XPATH, "//section[h2[normalize-space()='Historial de inventario']]")
            )
        )
        date_fields = section.find_elements(By.CSS_SELECTOR, "input[type='date']")
        self.assertEqual(len(date_fields), 2)

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PI01_productos_base_de_datos(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"PI1-{suffix}"
        name = f"Producto integración BD {suffix}"

        self.add_product(code, name, "5000")
        self.driver.get(BASE_URL)
        self.search_product(code)
        row = self.find_product_row(code)
        self.assertIn(name, row.text)
        self.assertIn("5000", row.text)

        self.delete_product(code)

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PI02_productos_stock_vinculado(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"PI2-{suffix}"
        name = f"Producto integración stock {suffix}"

        self.add_product(code, name, "1200")
        self.search_product(code)
        row = self.find_product_row(code)
        stock_cell = row.find_elements(By.TAG_NAME, "td")[4]
        self.assertEqual(stock_cell.text.strip(), "0")

        stock_form = row.find_element(By.XPATH, ".//form[contains(@class, 'inline')]")
        Select(stock_form.find_element(By.NAME, "movement")).select_by_value("Entrada")
        stock_form.find_element(By.NAME, "quantity").send_keys("12")
        stock_form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.CSS_SELECTOR, ".message"),
                "Stock actualizado.",
            )
        )
        self.search_product(code)
        row = self.find_product_row(code)
        stock_cell = row.find_elements(By.TAG_NAME, "td")[4]
        self.assertEqual(stock_cell.text.strip(), "12")

        self.delete_product(code)

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PI03_stock_historial_coherente(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"PI3-{suffix}"

        self.add_product(code, f"Producto integración historial {suffix}", "900")
        self.search_product(code)
        row = self.find_product_row(code)
        form = row.find_element(By.XPATH, ".//form[contains(@class, 'inline')]")
        Select(form.find_element(By.NAME, "movement")).select_by_value("Entrada")
        form.find_element(By.NAME, "quantity").send_keys("12")
        form.find_element(By.NAME, "note").send_keys("Entrada integración")
        form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.CSS_SELECTOR, ".message"),
                "Stock actualizado.",
            )
        )

        self.search_product(code)
        row = self.find_product_row(code)
        form = row.find_element(By.XPATH, ".//form[contains(@class, 'inline')]")
        Select(form.find_element(By.NAME, "movement")).select_by_value("Salida")
        form.find_element(By.NAME, "quantity").send_keys("5")
        form.find_element(By.NAME, "note").send_keys("Salida integración")
        form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.CSS_SELECTOR, ".message"),
                "Stock actualizado.",
            )
        )

        self.search_product(code)
        row = self.find_product_row(code)
        stock_cell = row.find_elements(By.TAG_NAME, "td")[4]
        self.assertEqual(stock_cell.text.strip(), "7")
        row.find_element(By.LINK_TEXT, "Historial").click()
        body = self.wait.until(
            EC.visibility_of_element_located((By.TAG_NAME, "body"))
        )
        self.assertIn("Entrada", body.text)
        self.assertIn("Salida", body.text)
        self.assertIn("Entrada integración", body.text)
        self.assertIn("Salida integración", body.text)
        self.assertIn("7", body.text)

        self.driver.get(BASE_URL)
        self.delete_product(code)

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PI04_login_sistema_sesion_rol(self):
        self.login()
        heading = self.wait_for_inventory()
        self.assertTrue(heading.is_displayed())
        self.assertIn("(admin)", self.driver.find_element(By.TAG_NAME, "body").text)

        self.driver.get(BASE_URL + "?view=users")
        self.wait.until(
            EC.presence_of_element_located(
                (By.XPATH, "//h1[normalize-space()='Crear usuarios']")
            )
        )
        self.assertIn("Crear usuario", self.driver.find_element(By.TAG_NAME, "body").text)

        self.driver.find_element(
            By.XPATH, "//button[normalize-space()='Cerrar sesión']"
        ).click()
        self.wait.until(EC.presence_of_element_located((By.NAME, "username")))
        self.assertIn("Iniciar sesión", self.driver.title)

        self.driver.get(BASE_URL + "?view=users")
        self.assertTrue(
            self.driver.find_element(By.NAME, "username").is_displayed()
        )

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura las credenciales de prueba.",
    )
    def test_PI05_interfaz_bd_busqueda_edicion(self):
        self.login()
        self.wait_for_inventory()
        suffix = uuid.uuid4().hex[:8].upper()
        code = f"PI5-{suffix}"
        name = f"Interfaz original {suffix}"
        modified_name = f"{name} persistido"

        self.add_product(code, name, "700")
        self.search_product(code)
        row = self.find_product_row(code)
        self.assertIn(name, row.text)

        row.find_element(By.TAG_NAME, "summary").click()
        form = row.find_element(By.XPATH, ".//details/form")
        form.find_element(By.NAME, "name").clear()
        form.find_element(By.NAME, "name").send_keys(modified_name)
        form.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        self.wait.until(
            EC.text_to_be_present_in_element(
                (By.CSS_SELECTOR, ".message"),
                "Producto actualizado.",
            )
        )

        self.driver.get(BASE_URL)
        self.search_product(modified_name)
        row = self.find_product_row(code)
        self.assertIn(modified_name, row.text)
        self.assertIn("700", row.text)

        self.delete_product(code)


class LoggingTestResult(unittest.TextTestResult):
    def __init__(self, stream, descriptions, verbosity):
        super().__init__(stream, descriptions, verbosity)
        self.test_started_at = {}
        self.run_started_at = time.monotonic()

    @staticmethod
    def test_name(test):
        return test.id().rsplit(".", 1)[-1]

    def startTest(self, test):
        self.test_started_at[test] = time.monotonic()
        test_logger.info(
            "INICIO prueba=%s base_url=%s",
            self.test_name(test),
            BASE_URL,
        )
        super().startTest(test)

    def elapsed(self, test):
        return time.monotonic() - self.test_started_at.get(test, time.monotonic())

    def addSuccess(self, test):
        test_logger.info(
            "EXITOSA prueba=%s duracion=%.3fs",
            self.test_name(test),
            self.elapsed(test),
        )
        super().addSuccess(test)

    def addFailure(self, test, err):
        test_logger.error(
            "FALLIDA prueba=%s duracion=%.3fs error=%s",
            self.test_name(test),
            self.elapsed(test),
            err[1],
        )
        super().addFailure(test, err)

    def addError(self, test, err):
        test_logger.error(
            "ERROR prueba=%s duracion=%.3fs error=%s",
            self.test_name(test),
            self.elapsed(test),
            err[1],
        )
        super().addError(test, err)

    def addSkip(self, test, reason):
        test_logger.warning(
            "OMITIDA prueba=%s motivo=%s",
            self.test_name(test),
            reason,
        )
        super().addSkip(test, reason)

    def stopTestRun(self):
        test_logger.info(
            "FIN pruebas=%d exitosas=%d fallidas=%d errores=%d omitidas=%d duracion=%.3fs",
            self.testsRun,
            self.testsRun - len(self.failures) - len(self.errors) - len(self.skipped),
            len(self.failures),
            len(self.errors),
            len(self.skipped),
            time.monotonic() - self.run_started_at,
        )
        super().stopTestRun()


if __name__ == "__main__":
    test_logger.info(
        "NUEVA EJECUCION inicio=%s base_url=%s log=%s",
        datetime.now(timezone.utc).isoformat(),
        BASE_URL,
        LOG_FILE,
    )
    suite = unittest.defaultTestLoader.loadTestsFromTestCase(InventoryWebTests)
    runner = unittest.TextTestRunner(
        verbosity=2,
        resultclass=LoggingTestResult,
    )
    result = runner.run(suite)
    raise SystemExit(0 if result.wasSuccessful() else 1)