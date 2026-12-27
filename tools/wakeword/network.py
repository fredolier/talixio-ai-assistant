"""
The word's own model: three small convolutions over the last 16 embeddings (1.96 s), then one number from 0 to 1. Trained
with JAX on a processor, written as ONNX with the input ([1, 16, 96]) and the output ([1, 1]) of openWakeWord's models, so the
phone and the PC run it as they are.
"""
import numpy as np

WIDTH, DEEP, KERNEL = 128, 64, 3
LAYERS = (("c1", 96, 1), ("c2", WIDTH, 1), ("c3", WIDTH, 2))  # name, channels in, dilation
LEFT = 16 - sum((KERNEL - 1) * d for _, _, d in LAYERS)  # frames left after the convolutions: no padding


def start(seed):
    rng = np.random.default_rng(seed)
    he = lambda shape, into: (rng.standard_normal(shape) * np.sqrt(2.0 / into)).astype(np.float32)
    zero = lambda n: np.zeros(n, np.float32)
    p = {"mean": zero(96), "scale": np.ones(96, np.float32)}
    for name, into, _ in LAYERS:
        p[name + "w"], p[name + "b"] = he((WIDTH, into, KERNEL), into * KERNEL), zero(WIDTH)
    p["d1w"], p["d1b"] = he((WIDTH * LEFT, DEEP), WIDTH * LEFT), zero(DEEP)
    p["d2w"], p["d2b"] = he((DEEP, 1), DEEP * 2), zero(1)
    return p


def logits(p, x, drop=None):
    """x: (N, 16, 96). drop(key, values): the training's dropout."""
    import jax, jax.numpy as jnp
    h = ((x - p["mean"]) * p["scale"]).transpose(0, 2, 1)
    for i, (name, _, d) in enumerate(LAYERS):
        h = jax.nn.relu(jax.lax.conv_general_dilated(h, p[name + "w"], (1,), "VALID", rhs_dilation=(d,)) + p[name + "b"][None, :, None])
        h = drop(i, h) if drop else h
    h = h.reshape(len(h), -1)
    h = jax.nn.relu(h @ p["d1w"] + p["d1b"])
    h = drop(len(LAYERS), h) if drop else h
    return (h @ p["d2w"] + p["d2b"])[:, 0]


def trainer(steps, peak, drop_part=0.2, decay=0.02, average=0.999):
    """(first state, one step): AdamW, and a slow average of the weights, which is what is kept."""
    import jax, jax.numpy as jnp, optax
    learns = lambda p: {k: ("fixed" if k in ("mean", "scale") else "learnt") for k in p}
    rate = optax.warmup_cosine_decay_schedule(peak / 20, peak, max(1, steps // 20), steps, peak / 100)
    opt = optax.multi_transform({"fixed": optax.set_to_zero(), "learnt": optax.chain(optax.clip_by_global_norm(1.0), optax.adamw(rate, weight_decay=decay))}, learns)

    def loss(p, x, y, weight, key):
        ks = jax.random.split(key, len(LAYERS) + 3)
        # hidden frames and values, and a little of another example: what is heard is never quite the same
        x = x * jax.random.bernoulli(ks[-1], 0.95, (len(x), 16, 1)) + 0.0
        x = x + jax.random.normal(ks[-2], x.shape) * 0.05 / p["scale"]
        z = logits(p, x, lambda i, h: h * jax.random.bernoulli(ks[i], 1 - drop_part, h.shape) / (1 - drop_part))
        each = optax.sigmoid_binary_cross_entropy(z, y * 0.98 + 0.01 * (y > 0))
        return jnp.sum(each * weight) / jnp.sum(weight)

    @jax.jit
    def step(state, x, y, weight):
        p, slow, s, key = state
        key, now = jax.random.split(key)
        value, g = jax.value_and_grad(loss)(p, x, y, weight, now)
        up, s = opt.update(g, s, p)
        p = optax.apply_updates(p, up)
        return (p, jax.tree.map(lambda a, b: a * average + b * (1 - average), slow, p), s, key), value

    return (lambda p, seed: (p, p, opt.init(p), jax.random.key(seed))), step


def score(p, x, at_once=16384):
    import jax
    run = _scorer()
    out = []
    for i in range(0, len(x), at_once):
        b = np.asarray(x[i: i + at_once], np.float32)
        n = len(b)
        if n < at_once:
            b = np.concatenate([b, np.zeros((at_once - n, 16, 96), np.float32)])
        out.append(np.asarray(run(p, b))[:n])
    return np.concatenate(out) if out else np.zeros(0, np.float32)


def _scorer(kept={}):
    if not kept:
        import jax
        kept["run"] = jax.jit(lambda p, x: jax.nn.sigmoid(logits(p, x)))
    return kept["run"]


def export(p, path):
    import onnx
    from onnx import TensorProto, helper, numpy_helper
    p = {k: np.asarray(v, np.float32) for k, v in p.items()}
    p["flat"] = np.array([1, WIDTH * LEFT], np.int64)
    n = helper.make_node
    nodes = [n("Sub", ["x", "mean"], ["x0"]), n("Mul", ["x0", "scale"], ["x1"]), n("Transpose", ["x1"], ["h0"], perm=[0, 2, 1])]
    h = "h0"
    for name, _, d in LAYERS:
        nodes += [n("Conv", [h, name + "w", name + "b"], [name + "z"], kernel_shape=[KERNEL], dilations=[d]), n("Relu", [name + "z"], [name + "h"])]
        h = name + "h"
    nodes += [n("Reshape", [h, "flat"], ["f"]), n("Gemm", ["f", "d1w", "d1b"], ["g1"]), n("Relu", ["g1"], ["r1"]), n("Gemm", ["r1", "d2w", "d2b"], ["g2"]), n("Sigmoid", ["g2"], ["score"])]
    graph = helper.make_graph(nodes, "talia", [helper.make_tensor_value_info("x", TensorProto.FLOAT, [1, 16, 96])],
                              [helper.make_tensor_value_info("score", TensorProto.FLOAT, [1, 1])], [numpy_helper.from_array(v, k) for k, v in p.items()])
    m = helper.make_model(graph, opset_imports=[helper.make_opsetid("", 13)], producer_name="talixio-wakeword")
    m.ir_version = 7  # read by ONNX Runtime 1.8 and later, Android's included
    onnx.checker.check_model(m)
    onnx.save(m, path)
