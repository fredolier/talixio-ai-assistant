plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

android {
    namespace = "com.talixio.talia"
    compileSdk = 35
    defaultConfig {
        applicationId = "com.talixio.talia"
        minSdk = 26
        // 1.133.0: Android 10's rules, so the JAR signature the assistant's server makes (src/ApkSigner.php) is accepted
        // (apps that target Android 11 or later must carry the v2 signature, which needs Android's own tools)
        targetSdk = 29
        // the assistant's VERSION file: one version for the server and the app
        val v = rootProject.file("../VERSION").readText().trim()
        versionName = v
        versionCode = v.split(".").let { (it[0].toInt() * 10000 + it[1].toInt()) * 100 + it[2].toInt() }
        // 1.151.0 (J6-1): the wake word's ONNX Runtime, for today's phones only (64-bit ARM): a smaller app
        ndk { abiFilters += listOf("arm64-v8a") }
    }
    // the native library compressed and extracted at install: the server's re-signing (ApkSigner) need not keep any alignment
    packaging { jniLibs { useLegacyPackaging = true } }
    buildTypes {
        debug {
            // 1.131.0: the test build installs beside the signed app (another id), to try Talia before the owner's key exists
            applicationIdSuffix = ".test"
            versionNameSuffix = "-test"
        }
        release {
            isMinifyEnabled = false
            // signed by the owner's key in CI only (TALIA_KEYSTORE…): never a key in this public repository
            val ks = System.getenv("TALIA_KEYSTORE")
            if (ks != null && file(ks).exists()) {
                signingConfig = signingConfigs.create("owner") {
                    storeFile = file(ks)
                    storePassword = System.getenv("TALIA_KEYSTORE_PASSWORD")
                    keyAlias = System.getenv("TALIA_KEY_ALIAS")
                    keyPassword = System.getenv("TALIA_KEY_PASSWORD")
                }
            }
        }
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    kotlinOptions { jvmTarget = "17" }
    // an app installed from the owner's server, not from a store: the store's target rule does not stop the build
    lint { disable += "ExpiredTargetSdkVersion"; checkReleaseBuilds = false }
}

dependencies {
    implementation("androidx.core:core-ktx:1.15.0")
    implementation("androidx.webkit:webkit:1.12.1")
    implementation("com.microsoft.onnxruntime:onnxruntime-android:1.32.0") // 1.151.0 (J6-1): the wake word, on the phone
}
