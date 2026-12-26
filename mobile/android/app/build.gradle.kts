plugins {
    id("com.android.application")
}

// Podpis pro obchod: jen když CI (nebo Váš počítač) dodá klíč z proměnných prostředí. Jinak je vydání nepodepsané.
val keystorePath: String? = System.getenv("ANDROID_KEYSTORE_PATH")?.takeIf { it.isNotBlank() }

android {
    namespace = "cz.spolecnyweb.app"
    compileSdk {
        version = release(37)
    }

    defaultConfig {
        applicationId = "cz.spolecnyweb.app"
        minSdk = 26
        // Google Play od 31. 8. 2026 chce u nových aplikací API 36 (ověřeno 26. 12. 2026,
        // developer.android.com/google/play/requirements/target-sdk).
        targetSdk = 36
        versionCode = 1
        versionName = "1.0"
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }

    androidResources {
        localeFilters += "cs"
    }

    signingConfigs {
        if (keystorePath != null) {
            create("obchod") {
                storeFile = file(keystorePath)
                storePassword = System.getenv("ANDROID_KEYSTORE_PASSWORD")
                keyAlias = System.getenv("ANDROID_KEY_ALIAS")
                keyPassword = System.getenv("ANDROID_KEY_PASSWORD")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            signingConfig = signingConfigs.findByName("obchod")
        }
    }

    // Dvě podoby: ostrá pro spolecnyweb.cz a zkušební pro staging (jiný název balíčku, jdou mít v telefonu vedle sebe).
    flavorDimensions += "sluzba"
    productFlavors {
        create("produkce") {
            dimension = "sluzba"
            buildConfigField("String", "SERVICE_URL", "\"https://spolecnyweb.cz\"")
            resValue("string", "app_name", "Společný WEB")
            manifestPlaceholders["linkHost"] = "spolecnyweb.cz"
            manifestPlaceholders["linkHouseHost"] = "*.spolecnyweb.cz"
        }
        create("staging") {
            dimension = "sluzba"
            applicationIdSuffix = ".staging"
            versionNameSuffix = "-staging"
            buildConfigField("String", "SERVICE_URL", "\"https://staging.spolecnyweb.cz\"")
            resValue("string", "app_name", "Společný WEB zkouška")
            // Na stagingu jsou domy v cestě /{zkratka}, ne na vlastních subdoménách.
            manifestPlaceholders["linkHost"] = "staging.spolecnyweb.cz"
            manifestPlaceholders["linkHouseHost"] = "staging.spolecnyweb.cz"
        }
    }

    buildFeatures {
        buildConfig = true
        resValues = true
        viewBinding = true
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    lint {
        abortOnError = true
        warningsAsErrors = false
        checkReleaseBuilds = true
    }
}

dependencies {
    implementation("androidx.core:core-ktx:1.20.0")
    implementation("androidx.appcompat:appcompat:1.8.0")
    implementation("androidx.browser:browser:1.10.0")
    implementation("com.google.android.material:material:1.14.0")
    implementation("com.google.androidbrowserhelper:androidbrowserhelper:2.8.0")
    // Čtečka QR ze Služeb Google Play: nepotřebuje oprávnění k fotoaparátu.
    implementation("com.google.android.gms:play-services-code-scanner:16.1.0")

    testImplementation("junit:junit:4.13.2")
    testImplementation("org.json:json:20250517")

    androidTestImplementation("androidx.test:runner:1.7.0")
    androidTestImplementation("androidx.test.ext:junit:1.3.0")
    androidTestImplementation("androidx.test.uiautomator:uiautomator:2.4.1")
}
