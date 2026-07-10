from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select
import time
import sys
import base64

# Arguments from PHP
job_title = sys.argv[1]
job_description = base64.b64decode(sys.argv[2]).decode("utf-8")
skills = sys.argv[3].split(",")
state = sys.argv[4]
city = sys.argv[5]
email = sys.argv[6]
apply_url = sys.argv[7]
# 🔐 Credentials from PHP
JOBISITE_USERNAME = sys.argv[8]
JOBISITE_PASSWORD = sys.argv[9]

skill_list = [s.strip() for s in skills]

print("ARGS OK")
print("TITLE:", job_title)
print("SKILLS:", skills)
print("LOGIN USER:", JOBISITE_USERNAME)
print("LOGIN PASS:", JOBISITE_PASSWORD)


# JOBISITE_USERNAME = "AR30"          # your username
# JOBISITE_PASSWORD = "testcase_Pass321@"

LOGIN_URL = "https://www.jobisite.com/employeeLoginPage.htm"

options = Options()
options.add_argument("--headless")
options.add_argument("--disable-gpu")
options.add_argument("--no-sandbox")
options.add_argument("--window-size=1920,1080")

driver = webdriver.Chrome(options=options)
wait = WebDriverWait(driver, 20)

try:
    print("Opening Jobisite recruiter login page...")
    driver.get(LOGIN_URL)

    username_input = wait.until(
        EC.presence_of_element_located((By.ID, "userName"))
    )
    password_input = driver.find_element(By.ID, "password")

    username_input.send_keys(JOBISITE_USERNAME)
    password_input.send_keys(JOBISITE_PASSWORD)

    login_btn = driver.find_element(By.ID, "login-form-submit")
    login_btn.click()

    wait.until(
        EC.presence_of_element_located(
            (By.XPATH, "//*[contains(text(),'Welcome')]")
        )
    )

    # print("✅ Recruiter login successful")

    # Handle cookie popup
    try:
        cookie_btn = WebDriverWait(driver, 5).until(
            EC.element_to_be_clickable(
                (By.XPATH,
                 "//button[contains(text(),'Accept') or contains(text(),'OK') or contains(text(),'Agree') or contains(text(),'Got it')]")
            )
        )
        cookie_btn.click()
        # print("✅ Cookie consent dismissed")
    except:
        pass

    # Force remove overlay (safety)
    driver.execute_script("""
    document.querySelectorAll(
        '.shareaholic-cookie-consent-message, \
         .shareaholic-cookie-consent-buttons, \
         .shareaholic-cookie-consent'
    ).forEach(el => el.remove());
    """)

    # Click "Post a job"
    post_job_link = wait.until(
        EC.element_to_be_clickable(
            (By.PARTIAL_LINK_TEXT, "Post a job")
        )
    )
    post_job_link.click()

    # print("✅ Clicked Post a job")

    # --- Fill Job Title ---
    wait.until(EC.presence_of_element_located((By.ID, "title"))).send_keys(
        job_title
    )

    # --- Skills ---
    driver.find_element(By.NAME, "skill1").send_keys(skill_list[0])

    if len(skill_list) > 1:
        driver.find_element(By.NAME, "skill2").send_keys(skill_list[1])

    if len(skill_list) > 2:
        driver.find_element(By.NAME, "skill3").send_keys(skill_list[2])

    driver.find_element(By.ID, "discription").send_keys(
        job_description
    )

    # --- State selection ---
    state_dropdown = Select(driver.find_element(By.ID, "state"))
    state_dropdown.select_by_visible_text(state)

    # --- City ---
    driver.find_element(By.NAME, "city").send_keys(city)

    # --- Email ---
    email_input = driver.find_element(By.ID, "email1")
    email_input.clear()
    email_input.send_keys(email)

    # print("✅ Job form filled")

    # --- Submit (JS click) ---
    submit_btn = driver.find_element(
        By.XPATH, "//a[contains(text(),'Submit')]"
    )
    driver.execute_script("arguments[0].click();", submit_btn)

    # print("✅ Job submitted to Jobisite")


except Exception as e:
    print("❌ Login failed:", e)

finally:
    time.sleep(12)
    driver.quit()
