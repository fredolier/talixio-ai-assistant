plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("org.jetbrains.kotlin.plugin.compose")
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
        // 1.164.0 (J6-1): the wake word's ONNX Runtime, for today's phones only (64-bit ARM): a smaller app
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
    buildFeatures { compose = true }
    sourceSets["main"].java.srcDir("../screens") // the screens and the turn, shared with the PC (desktop/)
    // the screens' tests, on the computer that builds (Robolectric): its Android comes from the same mirror as the rest
    testOptions.unitTests {
        isIncludeAndroidResources = true
        all { it.systemProperty("robolectric.dependency.repo.url", "https://maven-central.storage-download.googleapis.com/maven2"); it.systemProperty("talia.shots", System.getProperty("talia.shots") ?: "") }
    }
    // an app installed from the owner's server, not from a store: the store's target rule does not stop the build
    lint { disable += "ExpiredTargetSdkVersion"; checkReleaseBuilds = false }
}

dependencies {
    implementation(project(":core"))
    implementation(platform("androidx.compose:compose-bom:2025.01.01"))
    implementation("androidx.compose.foundation:foundation")
    implementation("androidx.activity:activity-compose:1.9.3")
    implementation("androidx.lifecycle:lifecycle-viewmodel-ktx:2.8.7")
    // the pairing code read by the camera, on the phone
    implementation("androidx.camera:camera-camera2:1.4.1")
    implementation("androidx.camera:camera-lifecycle:1.4.1")
    implementation("androidx.camera:camera-view:1.4.1")
    implementation("com.google.zxing:core:3.5.3")
    implementation("com.microsoft.onnxruntime:onnxruntime-android:1.32.0") // 1.164.0 (J6-1): the wake word, on the phone
    testImplementation(testFixtures(project(":core"))) // the assistant of the tests
    testImplementation("org.robolectric:robolectric:4.14.1")
    testImplementation("androidx.compose.ui:ui-test-junit4")
    debugImplementation("androidx.compose.ui:ui-test-manifest")
}
