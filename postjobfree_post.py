from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
from selenium.webdriver.support import expected_conditions as EC
import time
import sys
import base64
import re
from html import unescape

def html_to_text(html):
    # Remove HTML tags
    text = re.sub(r'<[^>]+>', '', html)
    # Decode HTML entities
    text = unescape(text)
    return text.strip()


# =========================
# Arguments from PHP
# =========================
job_title = sys.argv[1]
job_description = base64.b64decode(sys.argv[2]).decode("utf-8")
skills = sys.argv[3].split(",")
state = sys.argv[4]
city = sys.argv[5]
email = sys.argv[6]
apply_url = sys.argv[7]
POSTJOBFREE_USERNAME = sys.argv[8]
POSTJOBFREE_PASSWORD = sys.argv[9]
company_name = sys.argv[10] if len(sys.argv) > 10 else ""

print("ARGS OK")

LOGIN_URL = "https://www.postjobfree.com/login"

# =========================
# Selenium Setup
# =========================
options = Options()
# options.add_argument("--headless")
options.add_argument("--disable-gpu")
options.add_argument("--no-sandbox")
options.add_argument("--window-size=1920,1080")

driver = webdriver.Chrome(options=options)
wait = WebDriverWait(driver, 20)

try:
    print("Opening PostJobFree login page...")
    driver.get(LOGIN_URL)

    # =========================
    # Correct Login Fields
    # =========================
    username_input = wait.until(
        EC.presence_of_element_located((By.ID, "userName"))
    )
    password_input = wait.until(
        EC.presence_of_element_located((By.ID, "accountPassword"))
    )

    username_input.clear()
    password_input.clear()

    username_input.send_keys(POSTJOBFREE_USERNAME)
    password_input.send_keys(POSTJOBFREE_PASSWORD)

    # =========================
    # Click Sign In
    # =========================
    sign_in_btn = wait.until(
        EC.element_to_be_clickable((By.ID, "signInButton"))
    )
    sign_in_btn.click()

    # Ensure login completed
    wait.until(EC.url_contains("postjobfree.com"))
    time.sleep(1)  # small buffer for session cookie

    print("Redirecting directly to Post Job page...")
    driver.get("https://www.postjobfree.com/post-job")

    # =========================
    # Wait for Job Form
    # =========================
    job_title_input = wait.until(
        EC.presence_of_element_located((By.ID, "jobTitle"))
    )

    # =========================
    # Fill Job Title
    # =========================
    job_title_input.clear()
    job_title_input.send_keys(job_title)

    # =========================
    # Fill Company Name
    # =========================
    company_name_input = wait.until(
        EC.presence_of_element_located((By.ID, "companyName"))
    )
    company_name_input.clear()
    company_name_input.send_keys(company_name)

    # =========================
    # Fill Job Description
    # =========================
    job_description_input = wait.until(
        EC.presence_of_element_located((By.ID, "jobDescription"))
    )
    job_description_input.clear()
    clean_description = html_to_text(job_description)
    job_description_input.send_keys(clean_description)

    # =========================
    # Fill Location
    # =========================
    location_input = wait.until(
        EC.presence_of_element_located((By.ID, "l"))
    )
    location_input.clear()
    location_input.send_keys(f"{city}, {state}")

    # =========================
    # Fill Salary (optional)
    # =========================
    try:
        salary_input = driver.find_element(By.ID, "salary")
        salary_input.clear()
        salary_input.send_keys("Negotiable")
    except:
        pass  # salary is optional

    # =========================
    # Click "Post Job"
    # =========================
    post_btn = wait.until(
        EC.element_to_be_clickable((By.ID, "Save"))
    )
    post_btn.click()

    # =========================
    # Confirm Job Posted
    # =========================
    wait.until(
        EC.presence_of_element_located(
            (By.XPATH, "//*[contains(text(),'You successfully posted')]")
        )
    )

    print("✅ Job successfully posted on PostJobFree")
    sys.exit(0)

except Exception as e:
    print("❌ Login failed:", e)
    driver.save_screenshot("postjobfree_login_error.png")
    sys.exit(1)

finally:
    time.sleep(5)
    driver.quit()
