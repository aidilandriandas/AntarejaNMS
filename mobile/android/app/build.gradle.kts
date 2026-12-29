// Aplikasi Android ANTAREJA NMS. Hanya memakai framework Android dan pustaka standar Kotlin (tanpa pustaka pihak ketiga).
plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

val buildNo = System.getenv("ANTAREJA_BUILD")?.toIntOrNull() ?: 1
val keystore = System.getenv("ANDROID_KEYSTORE_FILE")?.takeIf { it.isNotBlank() && file(it).exists() }

android {
    namespace = "id.antareja.nms"
    compileSdk = 34

    defaultConfig {
        applicationId = "id.antareja.nms"
        minSdk = 26
        targetSdk = 34
        versionCode = buildNo
        versionName = "1.0.$buildNo"
    }

    signingConfigs {
        if (keystore != null) {
            create("antareja") {
                storeFile = file(keystore)
                storePassword = System.getenv("ANDROID_KEYSTORE_PASSWORD")
                keyAlias = System.getenv("ANDROID_KEY_ALIAS")
                keyPassword = System.getenv("ANDROID_KEY_PASSWORD")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            // Tanpa kunci rilis (secret GitHub belum diisi) APK ditandatangani kunci debug: bisa dipasang,
            // tapi pembaruan ke APK berkunci rilis nanti butuh hapus pasang ulang.
            signingConfig = if (keystore != null) signingConfigs.getByName("antareja") else signingConfigs.getByName("debug")
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    kotlinOptions {
        jvmTarget = "17"
    }
    buildFeatures {
        buildConfig = true
    }
    lint {
        abortOnError = true
        checkReleaseBuilds = true
    }
}
