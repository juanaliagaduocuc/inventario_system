"""Browser-based smoke tests for the inventory application."""

import os
import unittest
import uuid

from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select
from selenium.webdriver.support.ui import WebDriverWait


BASE_URL = os.getenv("WEBTEST_BASE_URL", "https://inventario-system.wasmer.app/index.php").rstrip("/")
BROWSER = os.getenv("SELENIUM_BROWSER", "chrome").strip().lower()
HEADLESS = os.getenv("SELENIUM_HEADLESS", "1").strip().lower() not in {"0", "false", "no"}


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

    def add_product(self, code, name, success_message="Producto agregado."):
        section = self.wait.until(
            EC.presence_of_element_located(
                (By.XPATH, "//section[h2[normalize-space()='Agregar producto']]")
            )
        )
        section.find_element(By.NAME, "code").send_keys(code)
        section.find_element(By.NAME, "name").send_keys(name)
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

    def test_invalid_login_shows_error(self):
        self.driver.find_element(By.NAME, "username").send_keys("usuario-webtest-inexistente")
        self.driver.find_element(By.NAME, "password").send_keys("clave-invalida-webtest")
        self.driver.find_element(By.CSS_SELECTOR, "button[type='submit']").click()

        error = self.wait.until(
            EC.visibility_of_element_located((By.CSS_SELECTOR, ".message.error"))
        )
        self.assertIn("incorrectos", error.text.lower())

    def test_login_fields_are_required(self):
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
    def test_wrong_password_for_existing_user_is_rejected(self):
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
    def test_valid_login_and_logout(self):
        self.login()
        heading = self.wait_for_inventory()
        self.assertTrue(heading.is_displayed())
        self.assertTrue(self.driver.find_element(By.LINK_TEXT, "Productos").is_displayed())

        self.driver.find_element(By.XPATH, "//button[normalize-space()='Cerrar sesión']").click()
        self.wait.until(EC.presence_of_element_located((By.NAME, "username")))
        self.assertTrue(self.driver.find_element(By.NAME, "password").is_displayed())

    @unittest.skipUnless(
        os.getenv("WEBTEST_USERNAME") and os.getenv("WEBTEST_PASSWORD"),
        "Configura WEBTEST_USERNAME y WEBTEST_PASSWORD para probar productos.",
    )
    def test_add_search_modify_duplicate_and_delete_product(self):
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
    def test_stock_entry_insufficient_output_and_history(self):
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
                    + "]]/td[4]",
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


if __name__ == "__main__":
    unittest.main()