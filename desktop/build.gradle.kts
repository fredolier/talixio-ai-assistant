import org.jetbrains.compose.desktop.application.dsl.TargetFormat

plugins {
    id("org.jetbrains.kotlin.jvm") version "2.0.21"
    id("org.jetbrains.kotlin.plugin.compose") version "2.0.21"
    id("org.jetbrains.compose") version "1.7.3"
}

val number = file("../VERSION").readText().trim()
val onWindows = System.getProperty("os.name").startsWith("Windows")

/** ONNX Runtime with this system's library only: whole, it holds five systems' and their debugging files. */
val onnx by configurations.creating { isTransitive = false }
val onnxHere by tasks.registering(Jar::class) {
    archiveFileName = "onnxruntime-here.jar"
    from({ zipTree(onnx.singleFile) }) {
        exclude("META-INF/*.SF", "META-INF/*.RSA", "**/*.pdb", "**/osx-*/**", "**/linux-aarch64/**", if (onWindows) "**/linux-x64/**" else "**/win-x64/**")
    }
}

/** The phone's words, colours and letters, this PC's own words over them (src/main/words): the shared screens' R and what it points to. */
val words by tasks.registering(Words::class) {
    phone = file("../android/app/src/main/res")
    own = file("src/main/words")
    into = layout.buildDirectory.dir("words")
}

dependencies {
    implementation(project(":core"))
    implementation(compose.desktop.currentOs)
    implementation("org.jetbrains.androidx.lifecycle:lifecycle-viewmodel:2.8.4")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-swing:1.9.0")
    implementation("org.json:json:20240303")
    implementation("net.java.dev.jna:jna:5.15.0")
    implementation(files(onnxHere))
    onnx("com.microsoft.onnxruntime:onnxruntime:1.22.0")
    testImplementation(testFixtures(project(":core")))
    testImplementation(kotlin("test-junit"))
    testImplementation(compose.desktop.uiTestJUnit4)
}

kotlin { jvmToolchain(21) }
sourceSets["main"].kotlin.srcDir("../android/screens")
sourceSets["main"].kotlin.srcDir(words.map { it.into.dir("kotlin") })
sourceSets["main"].resources.srcDir(words.map { it.into.dir("resources") })

tasks.processResources {
    val version = number
    inputs.property("version", version)
    filesMatching("version.txt") { expand("version" to version) }
}

tasks.test {
    systemProperty("talia.shots", System.getProperty("talia.shots") ?: "") // a folder: the screens are written there
    systemProperty("talia.installed", System.getProperty("talia.installed") ?: "") // Talia.exe, once installed: tried for real
    systemProperty("talia.installer", System.getProperty("talia.installer") ?: "") // and its installer
    testLogging { events("passed", "failed", "skipped"); exceptionFormat = org.gradle.api.tasks.testing.logging.TestExceptionFormat.FULL }
}

compose.desktop.application {
    mainClass = "com.talixio.talia.MainKt"
    jvmArgs += listOf("-Xmx512m", "-Djava.net.useSystemProxies=true", "-Dfile.encoding=UTF-8")
    nativeDistributions {
        targetFormats(TargetFormat.AppImage)
        packageName = "Talia"
        packageVersion = number
        description = "Talia"
        vendor = "Talixio"
        modules("jdk.httpserver", "jdk.crypto.ec", "jdk.localedata", "jdk.unsupported")
        windows { iconFile = file("src/main/resources/talia.ico") }
    }
}
